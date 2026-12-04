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
 * Alerts guardians when a linked learner has overdue fees.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\guardian;

use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\messenger;

/**
 * Sends a linked learner's guardians a one-off alert when the learner falls
 * into fee arrears, and records what has been sent so it never repeats.
 *
 * Driven by the notify_guardian_arrears scheduled task. For each overdue
 * charge, a guardian is alerted at most once (tracked in the guardianalerts
 * table keyed by guardian + charge), so a daily run only emails when a new
 * charge has gone overdue — not every tick. Each guardian receives a single
 * digest per learner naming the outstanding balance and a portal deep-link,
 * rather than one message per charge. Gated by the fees kill-switch, the
 * guardian portal switch, a dedicated guardian-arrears opt-in (separate from
 * the application-status alert switch, since these are financial notices), and
 * — inside the messenger — the communication kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class arrears_notifier {
    /** The alert-log table used for once-per-charge idempotency. */
    const TABLE = 'local_educheckoutsms_core_guardianalerts';

    /** Maximum overdue charges to process per run, so a backlog cannot starve cron. */
    const BATCH = 200;

    /**
     * Whether guardian arrears alerts should run.
     *
     * Requires fees, the guardian portal, and the dedicated guardian-arrears
     * opt-in all to be on. This opt-in is deliberately separate from the
     * application-status alert switch so enabling course-status messages never
     * silently opts a site into financial notices. The messenger's own
     * communication kill-switch is enforced per send.
     *
     * @return bool True when arrears alerts are enabled.
     */
    public static function is_enabled(): bool {
        return charge_manager::is_enabled()
            && guardian_manager::is_enabled()
            && (string) get_config('local_educheckoutsms_core', 'guardian_arrears_enabled') === '1';
    }

    /**
     * Alerts guardians of any newly-overdue charges for their linked learners.
     *
     * Idempotent: a guardian is alerted once per overdue charge. A send failure
     * (e.g. messaging disabled) leaves the charge unrecorded so a later run can
     * retry it. Returns the number of guardian alerts sent this run.
     *
     * @param  int $limit The maximum number of overdue charges to consider.
     * @return int         The number of alerts sent.
     */
    public static function run(int $limit = self::BATCH): int {
        global $DB;

        if (!self::is_enabled()) {
            return 0;
        }

        // Select overdue charges that still have a guardian to alert, filtered
        // in SQL before the cap so the window advances past charges that are
        // already fully alerted or whose learner has no guardian — otherwise a
        // capped batch could stick on the same non-alertable prefix forever.
        $charges = self::get_alertable_charges($limit);
        if (!$charges) {
            return 0;
        }

        // Group by learner so each learner's guardians get one digest rather
        // than a message per charge.
        $bylearner = [];
        foreach ($charges as $charge) {
            $bylearner[(int) $charge->userid][] = $charge;
        }

        // Preload every alert already recorded for this batch's charges, so the
        // per-guardian freshness check below is an in-memory lookup rather than
        // one query for each (guardian, charge) pair.
        $alerted = [];
        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($charges), SQL_PARAMS_NAMED);
        $existingalerts = $DB->get_records_select(
            self::TABLE,
            "chargeid $insql",
            $inparams,
            '',
            'id, guardianid, chargeid'
        );
        foreach ($existingalerts as $alertrow) {
            $alerted[(int) $alertrow->guardianid . ':' . (int) $alertrow->chargeid] = true;
        }

        $sent = 0;
        foreach ($bylearner as $learnerid => $learnercharges) {
            $guardians = guardian_manager::get_guardian_users($learnerid);
            if (!$guardians) {
                continue;
            }

            // Re-read each charge's current state: a payment may have landed
            // since the batch was selected, so a now-settled charge must not
            // trigger a stale alert or be recorded as alerted.
            $owing = array_filter(
                $learnercharges,
                static fn($charge) => self::still_overdue((int) $charge->id)
            );
            if (!$owing) {
                continue;
            }

            foreach ($guardians as $guardian) {
                // The still-owing charges this guardian has not been alerted
                // about, read from the preloaded alert set.
                $fresh = [];
                foreach ($owing as $charge) {
                    if (!isset($alerted[(int) $guardian->id . ':' . (int) $charge->id])) {
                        $fresh[] = (int) $charge->id;
                    }
                }
                if (!$fresh) {
                    continue;
                }

                if (self::notify($guardian, $learnerid)) {
                    // Security-lint: ignore P1 (per-alert insert, concurrency-guarded; batch capped at self::BATCH).
                    foreach ($fresh as $chargeid) {
                        self::record((int) $guardian->id, $learnerid, $chargeid);
                    }
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * Returns overdue charges that still have a guardian left to alert.
     *
     * Filters in SQL — outstanding, past due, and with at least one linked
     * guardian who has no alert row for the charge yet — before the cap, so the
     * batch is always fresh alertable work and never stalls behind already-sent
     * or guardian-less charges beyond the limit.
     *
     * @param  int   $limit The maximum number of charges to return.
     * @return array         Charge records keyed by id.
     */
    private static function get_alertable_charges(int $limit): array {
        global $DB;

        // The guardian must be consent-granted, matching get_guardian_users():
        // a charge whose learner has only pending guardians is not alertable, so
        // it must not occupy the capped window and starve later learners.
        $sql = "SELECT c.*
                  FROM {" . charge_manager::TABLE . "} c
                 WHERE c.status = :status
                   AND c.duedate IS NOT NULL
                   AND c.duedate < :now
                   AND EXISTS (
                           SELECT 1
                             FROM {local_educheckoutsms_core_guardians} g
                            WHERE g.learnerid = c.userid
                              AND g.consentstatus = :granted
                              AND NOT EXISTS (
                                      SELECT 1
                                        FROM {" . self::TABLE . "} a
                                       WHERE a.chargeid = c.id
                                         AND a.guardianid = g.guardianid))
              ORDER BY c.userid ASC, c.duedate ASC, c.id ASC";

        return $DB->get_records_sql($sql, [
            'status'  => charge_manager::STATUS_OUTSTANDING,
            'now'     => time(),
            'granted' => guardian_manager::CONSENT_GRANTED,
        ], 0, $limit);
    }

    /**
     * Whether a charge is, right now, still outstanding and past its due date.
     *
     * Re-read at send time to guard against a payment that settled after the
     * batch was selected.
     *
     * @param  int  $chargeid The charge id.
     * @return bool           True if the charge is still genuinely overdue.
     */
    private static function still_overdue(int $chargeid): bool {
        $charge = charge_manager::get($chargeid);

        return $charge
            && $charge->status === charge_manager::STATUS_OUTSTANDING
            && !empty($charge->duedate)
            && (int) $charge->duedate < time()
            && charge_manager::outstanding_amount($charge) > 0;
    }

    /**
     * Sends one arrears digest to a guardian about a learner.
     *
     * @param  \stdClass $guardian  The guardian user record.
     * @param  int       $learnerid The learner in arrears.
     * @return bool                 True if the message was accepted for delivery.
     */
    private static function notify(\stdClass $guardian, int $learnerid): bool {
        $learner = \core_user::get_user($learnerid);
        $wardname = $learner
            ? fullname($learner)
            : get_string('guardian_user_deleted', 'local_educheckoutsms_core');

        $subject = get_string('guardian_arrears_subject', 'local_educheckoutsms_core', $wardname);
        $body = get_string('guardian_arrears_body', 'local_educheckoutsms_core', (object) [
            'ward'    => $wardname,
            'balance' => format_float(charge_manager::balance($learnerid), 2),
            'url'     => (new \moodle_url(
                '/local/educheckoutsms_core/guardian.php',
                ['learnerid' => $learnerid]
            ))->out(false),
        ]);

        return messenger::notify_user($guardian, 'guardian_alert', $subject, $body);
    }

    /**
     * Records that a guardian has been alerted about a charge.
     *
     * The unique (guardianid, chargeid) index guards against a concurrent
     * duplicate, so a pre-check keeps the common path free of exceptions.
     *
     * @param  int  $guardianid The guardian user id.
     * @param  int  $learnerid  The learner user id.
     * @param  int  $chargeid   The charge the alert covered.
     * @return void
     */
    private static function record(int $guardianid, int $learnerid, int $chargeid): void {
        global $DB;

        if ($DB->record_exists(self::TABLE, ['guardianid' => $guardianid, 'chargeid' => $chargeid])) {
            return;
        }

        $DB->insert_record(self::TABLE, (object) [
            'guardianid'  => $guardianid,
            'learnerid'   => $learnerid,
            'chargeid'    => $chargeid,
            'timecreated' => time(),
        ]);
    }
}
