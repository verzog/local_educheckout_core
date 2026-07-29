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
 * Core enrolment event observer for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Event observer for EducheckoutSMS Platform core.
 *
 * Listens to Moodle's core enrolment events and keeps
 * mdl_local_educheckoutsms_core_enrolments in sync with mdl_user_enrolments.
 *
 * Design principles:
 *   - Observe CORE events only — no direct calls to GPL storefront plugins.
 *   - The GPL storefront (enrol_educheckout) fires standard Moodle enrolment
 *     events, so it is covered automatically.
 *   - Any other enrolment method (manual, CSV, self-enrol) is also covered.
 *   - Pathway tagging is done by asking each active pathway if it owns the
 *     enrolment via base_provider::owns_enrolment(). First claim wins.
 *     If no pathway claims the enrolment, pathway is recorded as null.
 *   - Errors are logged and swallowed — a platform observer failure must
 *     never prevent Moodle's own enrolment from completing.
 *
 * Enrolment status values (mirrors mdl_user_enrolments.status):
 *   0 = active
 *   1 = suspended  (enrolment exists but learner cannot access the course)
 *   2 = withdrawn   (used only in platform table — hard-deleted in Moodle)
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class observer
{
    // Event handlers.

    /**
     * Handles \core\event\user_enrolment_created.
     *
     * Creates a new platform enrolment record for the user/course pair,
     * detects which pathway (if any) owns the enrolment, and stores start
     * and end dates from the Moodle enrolment instance.
     *
     * @param  \core\event\user_enrolment_created $event
     * @param  bool                               $assessfees Whether to run fee-structure
     *                                                         assessment; false on a backfill.
     * @return void
     */
    public static function enrolment_created(
        \core\event\user_enrolment_created $event,
        bool $assessfees = true
    ): void {
        try {
            global $DB;

            $userid   = $event->relateduserid;
            $courseid = $event->courseid;

            // Guard: skip enrolments not associated with a real course
            // (e.g. site-level enrolments at courseid = 1).
            if ($courseid <= 1) {
                return;
            }

            // Guard: skip if we already have a record for this pair.
            // This can happen if a learner is re-enrolled after withdrawal —
            // in that case, update the existing record instead.
            $existing = $DB->get_record(
                'local_educheckoutsms_core_enrolments',
                ['userid' => $userid, 'courseid' => $courseid],
                '*',
                IGNORE_MISSING
            );

            // Pull timestart and timeend from the Moodle enrolment instance.
            $userenrolment = $DB->get_record(
                'user_enrolments',
                ['id' => $event->objectid],
                'timestart, timeend',
                IGNORE_MISSING
            );

            $timestart = $userenrolment ? (int) $userenrolment->timestart : 0;
            $timeend   = $userenrolment ? (int) $userenrolment->timeend : 0;
            $now       = time();

            // Detect which pathway owns this enrolment.
            $pathway = self::detect_pathway($userid, $courseid);

            // Ensure the user has an EducheckoutSMS identity record. First touch
            // records the originating pathway; later enrolments never overwrite it.
            user_manager::ensure_record($userid, $pathway);

            if ($existing) {
                // Re-enrolment — reactivate the existing record.
                $DB->update_record('local_educheckoutsms_core_enrolments', (object) [
                    'id'           => $existing->id,
                    'status'       => 0, // Active.
                    'pathway'      => $pathway ?? $existing->pathway,
                    'timemodified' => $now,
                    'timestart'    => $timestart ?: $existing->timestart,
                    'timeend'      => $timeend ?: $existing->timeend,
                ]);
            } else {
                // New enrolment — insert fresh record.
                $DB->insert_record('local_educheckoutsms_core_enrolments', (object) [
                    'userid'       => $userid,
                    'courseid'     => $courseid,
                    'pathway'      => $pathway,
                    'status'       => 0, // Active.
                    'timecreated'  => $now,
                    'timemodified' => $now,
                    'timestart'    => $timestart,
                    'timeend'      => $timeend,
                ]);
            }

            // Auto-assess any matching enrolment fee structures. Idempotent and
            // gated by the fees kill-switch, so a re-enrolment never charges the
            // same fee twice and nothing happens while fees are disabled. Skipped
            // on the backfill path (a pre-existing enrolment being updated is not
            // a new enrolment, so it must not raise a fresh fee).
            if ($assessfees) {
                fee\fee_structure_manager::assess_for_enrolment($userid, $courseid, $pathway);
            }
        } catch (\Throwable $e) {
            // Log but do not re-throw — must never block Moodle's enrolment.
            debugging(
                'local_educheckoutsms_core observer::enrolment_created failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Handles \core\event\user_enrolment_updated.
     *
     * Syncs status changes — primarily suspension and re-activation.
     * Also updates timestart/timeend if the admin changed them.
     *
     * @param  \core\event\user_enrolment_updated $event
     * @return void
     */
    public static function enrolment_updated(\core\event\user_enrolment_updated $event): void {
        try {
            global $DB;

            $userid   = $event->relateduserid;
            $courseid = $event->courseid;

            if ($courseid <= 1) {
                return;
            }

            $record = $DB->get_record(
                'local_educheckoutsms_core_enrolments',
                ['userid' => $userid, 'courseid' => $courseid],
                '*',
                IGNORE_MISSING
            );

            if (!$record) {
                // No platform record exists yet — create one now.
                // This handles the edge case where an enrolment predates the
                // platform installation. Do not assess fees here: this is a
                // backfill of an old enrolment, not a new one.
                self::enrolment_created(
                    \core\event\user_enrolment_created::create_from_userid_and_courseid(
                        $userid,
                        $courseid
                    ),
                    false
                );
                return;
            }

            // Read current status from Moodle's enrolment table.
            $userenrolment = $DB->get_record(
                'user_enrolments',
                ['id' => $event->objectid],
                'status, timestart, timeend',
                IGNORE_MISSING
            );

            if (!$userenrolment) {
                return;
            }

            // Map Moodle status (0=active, 1=suspended) to platform status.
            // Platform also uses 2=withdrawn (written on deletion, not here).
            $platformstatus = (int) $userenrolment->status === 0 ? 0 : 1;

            $DB->update_record('local_educheckoutsms_core_enrolments', (object) [
                'id'           => $record->id,
                'status'       => $platformstatus,
                'timemodified' => time(),
                'timestart'    => (int) $userenrolment->timestart,
                'timeend'      => (int) $userenrolment->timeend,
            ]);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core observer::enrolment_updated failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Handles \core\event\user_enrolment_deleted.
     *
     * Marks the platform enrolment record as withdrawn (status = 2).
     * The record is retained — it is needed for historical reporting
     * (AVETMISS, VDS, TCSI all require withdrawn enrolment data).
     * Hard deletion is never performed by this observer.
     *
     * @param  \core\event\user_enrolment_deleted $event
     * @return void
     */
    public static function enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        try {
            global $DB;

            $userid   = $event->relateduserid;
            $courseid = $event->courseid;

            if ($courseid <= 1) {
                return;
            }

            $record = $DB->get_record(
                'local_educheckoutsms_core_enrolments',
                ['userid' => $userid, 'courseid' => $courseid],
                'id',
                IGNORE_MISSING
            );

            if (!$record) {
                return;
            }

            $DB->update_record('local_educheckoutsms_core_enrolments', (object) [
                'id'           => $record->id,
                'status'       => 2, // Withdrawn.
                'timemodified' => time(),
            ]);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core observer::enrolment_deleted failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Handles \core\event\course_completed.
     *
     * When auto-issue is enabled, issues a certificate to the learner who
     * completed the course — unless they already hold a current (unexpired)
     * certificate for it. Errors are logged and swallowed so a certificate
     * failure never stops Moodle recording the completion.
     *
     * @param  \core\event\course_completed $event
     * @return void
     */
    public static function course_completed(\core\event\course_completed $event): void {
        try {
            // Gated behind an admin opt-in; off by default.
            if ((string) get_config('local_educheckoutsms_core', 'autoissue_certificates') !== '1') {
                return;
            }

            $userid   = $event->relateduserid;
            $courseid = $event->courseid;

            if ($courseid <= 1) {
                return;
            }

            // Serialise issuance for this learner+course with a lock, so two
            // concurrent completion events cannot both pass the duplicate check
            // and issue two certificates. Whoever holds the lock issues; the
            // other waits, then sees the new certificate and skips.
            $lockfactory = \core\lock\lock_config::get_lock_factory('local_educheckoutsms_core_certificate');
            $lock = $lockfactory->get_lock("issue_{$courseid}_{$userid}", 10);

            if (!$lock) {
                // Another process is already issuing for this learner+course.
                return;
            }

            try {
                // A re-aggregated completion can fire this event again; never
                // issue a second certificate while a current one still exists.
                if (!self::has_current_certificate($userid, $courseid)) {
                    certificate\manager::issue($userid, $courseid);
                }
            } finally {
                $lock->release();
            }
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core observer::course_completed failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    // Private helpers.

    /**
     * Detects which pathway owns a given user/course enrolment.
     *
     * Asks each active pathway's provider whether it claims this enrolment
     * via base_provider::owns_enrolment(). The first pathway to return true
     * is used. If no pathway claims the enrolment, null is returned and the
     * enrolment is recorded as unowned — it still counts toward the total
     * enrolment figure used for tier calculations.
     *
     * @param  int         $userid   Moodle user ID.
     * @param  int         $courseid Moodle course ID.
     * @return string|null           Pathway machine name, or null if unclaimed.
     */
    private static function detect_pathway(int $userid, int $courseid): ?string {
        $pathways = pathway_registry::get_active_pathways();

        foreach ($pathways as $name => $class) {
            try {
                if ($class::owns_enrolment($userid, $courseid)) {
                    return $name;
                }
            } catch (\Throwable $e) {
                debugging(sprintf(
                    'local_educheckoutsms_core: pathway "%s" threw an error in owns_enrolment(): %s',
                    $name,
                    $e->getMessage()
                ), DEBUG_DEVELOPER);
            }
        }

        return null;
    }

    /**
     * Returns true if the user already holds a current certificate for a course.
     *
     * "Current" means a certificate row exists with no expiry, or an expiry
     * still in the future. Used to avoid issuing duplicates when a course
     * completion is re-aggregated.
     *
     * @param  int $userid   Moodle user ID.
     * @param  int $courseid Moodle course ID.
     * @return bool
     */
    private static function has_current_certificate(int $userid, int $courseid): bool {
        global $DB;

        $select = 'userid = :userid AND courseid = :courseid '
                . 'AND (timeexpiry IS NULL OR timeexpiry > :now)';

        return $DB->record_exists_select('local_educheckoutsms_core_certificates', $select, [
            'userid'   => $userid,
            'courseid' => $courseid,
            'now'      => time(),
        ]);
    }
}
