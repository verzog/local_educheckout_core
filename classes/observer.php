<?php
// This file is part of EduCheckout Platform — https://educheckout.com
//
// EduCheckout Platform is proprietary software. Unauthorised copying,
// modification, distribution, or use of this software, via any medium,
// is strictly prohibited unless explicitly authorised in writing by
// Vernon Spain.
//
// @package    local_educheckout_core
// @copyright  2025 Vernon Spain (https://educheckout.com)
// @author     Vernon Spain <hello@educheckout.com>
// @license    Proprietary — see LICENSE.txt in the plugin root for full terms

namespace local_educheckout_core;

defined('MOODLE_INTERNAL') || die();

/**
 * Event observer for EduCheckout Platform core.
 *
 * Listens to Moodle's core enrolment events and keeps
 * mdl_educheckout_core_enrolments in sync with mdl_user_enrolments.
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
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class observer
{

    // -----------------------------------------------------------------------
    // Event handlers
    // -----------------------------------------------------------------------

    /**
     * Handles \core\event\user_enrolment_created.
     *
     * Creates a new platform enrolment record for the user/course pair,
     * detects which pathway (if any) owns the enrolment, and stores start
     * and end dates from the Moodle enrolment instance.
     *
     * @param  \core\event\user_enrolment_created $event
     * @return void
     */
    public static function enrolment_created(\core\event\user_enrolment_created $event) : void
    {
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
                'educheckout_core_enrolments',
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
            $timeend   = $userenrolment ? (int) $userenrolment->timeend   : 0;
            $now       = time();

            // Detect which pathway owns this enrolment.
            $pathway = self::detect_pathway($userid, $courseid);

            if ($existing) {
                // Re-enrolment — reactivate the existing record.
                $DB->update_record('educheckout_core_enrolments', (object) [
                    'id'           => $existing->id,
                    'status'       => 0, // active
                    'pathway'      => $pathway ?? $existing->pathway,
                    'timemodified' => $now,
                    'timestart'    => $timestart ?: $existing->timestart,
                    'timeend'      => $timeend   ?: $existing->timeend,
                ]);
            }
            else {
                // New enrolment — insert fresh record.
                $DB->insert_record('educheckout_core_enrolments', (object) [
                    'userid'       => $userid,
                    'courseid'     => $courseid,
                    'pathway'      => $pathway,
                    'status'       => 0, // active
                    'timecreated'  => $now,
                    'timemodified' => $now,
                    'timestart'    => $timestart,
                    'timeend'      => $timeend,
                ]);
            }
        }
        catch (\Throwable $e) {
            // Log but do not re-throw — must never block Moodle's enrolment.
            debugging(
                'local_educheckout_core observer::enrolment_created failed: ' . $e->getMessage(),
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
    public static function enrolment_updated(\core\event\user_enrolment_updated $event) : void
    {
        try {
            global $DB;

            $userid   = $event->relateduserid;
            $courseid = $event->courseid;

            if ($courseid <= 1) {
                return;
            }

            $record = $DB->get_record(
                'educheckout_core_enrolments',
                ['userid' => $userid, 'courseid' => $courseid],
                '*',
                IGNORE_MISSING
            );

            if (!$record) {
                // No platform record exists yet — create one now.
                // This handles the edge case where an enrolment predates the
                // platform installation.
                self::enrolment_created(
                    \core\event\user_enrolment_created::create_from_userid_and_courseid(
                        $userid,
                        $courseid
                    )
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

            $DB->update_record('educheckout_core_enrolments', (object) [
                'id'           => $record->id,
                'status'       => $platformstatus,
                'timemodified' => time(),
                'timestart'    => (int) $userenrolment->timestart,
                'timeend'      => (int) $userenrolment->timeend,
            ]);
        }
        catch (\Throwable $e) {
            debugging(
                'local_educheckout_core observer::enrolment_updated failed: ' . $e->getMessage(),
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
    public static function enrolment_deleted(\core\event\user_enrolment_deleted $event) : void
    {
        try {
            global $DB;

            $userid   = $event->relateduserid;
            $courseid = $event->courseid;

            if ($courseid <= 1) {
                return;
            }

            $record = $DB->get_record(
                'educheckout_core_enrolments',
                ['userid' => $userid, 'courseid' => $courseid],
                'id',
                IGNORE_MISSING
            );

            if (!$record) {
                return;
            }

            $DB->update_record('educheckout_core_enrolments', (object) [
                'id'           => $record->id,
                'status'       => 2, // withdrawn
                'timemodified' => time(),
            ]);
        }
        catch (\Throwable $e) {
            debugging(
                'local_educheckout_core observer::enrolment_deleted failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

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
    private static function detect_pathway(int $userid, int $courseid) : ?string
    {
        $pathways = pathway_registry::get_active_pathways();

        foreach ($pathways as $name => $class) {
            try {
                if ($class::owns_enrolment($userid, $courseid)) {
                    return $name;
                }
            }
            catch (\Throwable $e) {
                debugging(sprintf(
                    'local_educheckout_core: pathway "%s" threw an error in owns_enrolment(): %s',
                    $name,
                    $e->getMessage()
                ), DEBUG_DEVELOPER);
            }
        }

        return null;
    }
}
