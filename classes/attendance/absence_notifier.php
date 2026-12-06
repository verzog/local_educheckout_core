<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EducheckoutSMS Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Alerts guardians when a linked learner is marked absent.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\attendance;

use local_educheckoutsms_core\guardian\guardian_manager;
use local_educheckoutsms_core\messenger;

/**
 * Sends a learner's guardians a one-off alert when the learner is marked absent.
 *
 * Driven by the notify_attendance_absences scheduled task. For each absence
 * mark, a guardian is alerted at most once (tracked in the absencealerts table
 * keyed by guardian + mark), so a daily run only messages when a new absence
 * has been recorded. Each guardian receives a single digest per learner naming
 * how many sessions were missed and a deep-link to the learner's attendance,
 * rather than one message per session. Only genuine (unexplained) absences
 * count — an excused absence or a late mark never alerts. Gated by the
 * attendance kill-switch, the guardian portal switch, a dedicated absence-alert
 * opt-in, and — inside the messenger — the communication kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class absence_notifier {
    /** The alert-log table used for once-per-mark idempotency. */
    const TABLE = 'local_educheckoutsms_core_absencealerts';

    /** Maximum absence marks to process per run, so a backlog cannot starve cron. */
    const BATCH = 200;

    /**
     * Whether guardian absence alerts should run.
     *
     * Requires attendance, the guardian portal, and the dedicated absence-alert
     * opt-in all to be on. The opt-in is deliberately separate from the arrears
     * and application-status switches so enabling one notice never silently
     * opts a site into another. The messenger's own communication kill-switch is
     * enforced per send.
     *
     * @return bool True when absence alerts are enabled.
     */
    public static function is_enabled(): bool {
        return attendance_manager::is_enabled()
            && guardian_manager::is_enabled()
            && (string) get_config('local_educheckoutsms_core', 'attendance_alerts_enabled') === '1';
    }

    /**
     * Alerts guardians of any newly-recorded absences for their linked learners.
     *
     * Idempotent: a guardian is alerted once per absence mark. A send failure
     * (e.g. messaging disabled) leaves the mark unrecorded so a later run can
     * retry it. Returns the number of guardian alerts sent this run.
     *
     * @param  int $limit The maximum number of absence marks to consider.
     * @return int         The number of alerts sent.
     */
    public static function run(int $limit = self::BATCH): int {
        global $DB;

        if (!self::is_enabled()) {
            return 0;
        }

        // Select absence marks that still have a guardian to alert, filtered in
        // SQL before the cap so the window advances past marks already fully
        // alerted or whose learner has no consent-granted guardian — otherwise a
        // capped batch could stick on the same non-alertable prefix forever.
        $absences = self::get_alertable_absences($limit);
        if (!$absences) {
            return 0;
        }

        // Group by learner so each learner's guardians get one digest per run.
        $bylearner = [];
        foreach ($absences as $absence) {
            $bylearner[(int) $absence->userid][] = $absence;
        }

        // Preload every alert already recorded for this batch's marks, so the
        // per-guardian freshness check below is an in-memory lookup rather than
        // one query for each (guardian, mark) pair.
        $alerted = [];
        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($absences), SQL_PARAMS_NAMED);
        $existingalerts = $DB->get_records_select(
            self::TABLE,
            "attendanceid $insql",
            $inparams,
            '',
            'id, guardianid, attendanceid'
        );
        foreach ($existingalerts as $alertrow) {
            $alerted[(int) $alertrow->guardianid . ':' . (int) $alertrow->attendanceid] = true;
        }

        $sent = 0;
        foreach ($bylearner as $learnerid => $learnerabsences) {
            $guardians = guardian_manager::get_guardian_users($learnerid);
            if (!$guardians) {
                continue;
            }

            // Re-read each mark's current status: an admin may have corrected a
            // mark to present/excused since the batch was selected, so a mark
            // that is no longer an absence must not alert or be recorded.
            $stillabsent = array_filter(
                $learnerabsences,
                static fn($absence) => self::still_absent((int) $absence->id)
            );
            if (!$stillabsent) {
                continue;
            }

            foreach ($guardians as $guardian) {
                // The absences this guardian has not been alerted about yet,
                // read from the preloaded alert set.
                $fresh = [];
                foreach ($stillabsent as $absence) {
                    if (!isset($alerted[(int) $guardian->id . ':' . (int) $absence->id])) {
                        $fresh[] = (int) $absence->id;
                    }
                }
                if (!$fresh) {
                    continue;
                }

                if (self::notify($guardian, $learnerid, count($fresh))) {
                    // Security-lint: ignore P1 (per-alert insert, concurrency-guarded; batch capped at self::BATCH).
                    foreach ($fresh as $attendanceid) {
                        self::record((int) $guardian->id, $learnerid, $attendanceid);
                    }
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * Returns absence marks that still have a guardian left to alert.
     *
     * Filters in SQL — status is absent, and the learner has at least one
     * consent-granted guardian with no alert row for the mark yet — before the
     * cap, so the batch is always fresh alertable work and never stalls behind
     * already-sent or guardian-less marks beyond the limit.
     *
     * @param  int   $limit The maximum number of marks to return.
     * @return array         Attendance records keyed by id.
     */
    private static function get_alertable_absences(int $limit): array {
        global $DB;

        // The guardian must be consent-granted, matching get_guardian_users():
        // a learner with only pending guardians is not alertable, so their
        // absence must not occupy the capped window and starve later learners.
        $sql = "SELECT a.*
                  FROM {" . attendance_manager::TABLE . "} a
                 WHERE a.status = :status
                   AND EXISTS (
                           SELECT 1
                             FROM {local_educheckoutsms_core_guardians} g
                            WHERE g.learnerid = a.userid
                              AND g.consentstatus = :granted
                              AND NOT EXISTS (
                                      SELECT 1
                                        FROM {" . self::TABLE . "} al
                                       WHERE al.attendanceid = a.id
                                         AND al.guardianid = g.guardianid))
              ORDER BY a.userid ASC, a.id ASC";

        return $DB->get_records_sql($sql, [
            'status'  => attendance_manager::STATUS_ABSENT,
            'granted' => guardian_manager::CONSENT_GRANTED,
        ], 0, $limit);
    }

    /**
     * Whether an attendance mark is, right now, still an absence.
     *
     * Re-read at send time to guard against a correction that landed after the
     * batch was selected.
     *
     * @param  int  $attendanceid The mark id.
     * @return bool               True if the mark still records an absence.
     */
    private static function still_absent(int $attendanceid): bool {
        $mark = attendance_manager::get($attendanceid);

        return $mark && $mark->status === attendance_manager::STATUS_ABSENT;
    }

    /**
     * Sends one absence digest to a guardian about a learner.
     *
     * @param  \stdClass $guardian  The guardian user record.
     * @param  int       $learnerid The absent learner.
     * @param  int       $count     How many newly-recorded absences it covers.
     * @return bool                 True if the message was accepted for delivery.
     */
    private static function notify(\stdClass $guardian, int $learnerid, int $count): bool {
        $learner = \core_user::get_user($learnerid);
        $wardname = $learner
            ? fullname($learner)
            : get_string('guardian_user_deleted', 'local_educheckoutsms_core');

        $subject = get_string('attendance_absence_subject', 'local_educheckoutsms_core', $wardname);
        $body = get_string('attendance_absence_body', 'local_educheckoutsms_core', (object) [
            'ward'  => $wardname,
            'count' => $count,
            'url'   => (new \moodle_url(
                '/local/educheckoutsms_core/myattendance.php',
                ['learnerid' => $learnerid]
            ))->out(false),
        ]);

        return messenger::notify_user($guardian, 'guardian_alert', $subject, $body);
    }

    /**
     * Removes the absence-alert rows for the given attendance marks.
     *
     * Called when marks are deleted so their alert log rows do not linger as
     * stale personal data pointing at a removed mark (there is no database-level
     * cascade).
     *
     * @param  int[] $attendanceids The mark ids whose alerts to remove.
     * @return void
     */
    public static function delete_for_marks(array $attendanceids): void {
        global $DB;

        if (!$attendanceids) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($attendanceids);
        // Security-lint: ignore S12 (internal alert cleanup; the caller that removes the marks triggers the audit event).
        $DB->delete_records_select(self::TABLE, "attendanceid $insql", $params);
    }

    /**
     * Records that a guardian has been alerted about an absence mark.
     *
     * The unique (guardianid, attendanceid) index guards against a concurrent
     * duplicate, so a pre-check keeps the common path free of exceptions.
     *
     * @param  int  $guardianid   The guardian user id.
     * @param  int  $learnerid    The learner user id.
     * @param  int  $attendanceid The mark the alert covered.
     * @return void
     */
    private static function record(int $guardianid, int $learnerid, int $attendanceid): void {
        global $DB;

        if ($DB->record_exists(self::TABLE, ['guardianid' => $guardianid, 'attendanceid' => $attendanceid])) {
            return;
        }

        $DB->insert_record(self::TABLE, (object) [
            'guardianid'   => $guardianid,
            'learnerid'    => $learnerid,
            'attendanceid' => $attendanceid,
            'timecreated'  => time(),
        ]);
    }
}
