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
 * Fee structures — rules that assess charges automatically.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

/**
 * Stores fee structures and applies the enrolment-triggered ones.
 *
 * A fee structure is a saved rule: an amount, an optional course and pathway it
 * targets (null means "any"), and when it applies. An 'enrolment' structure
 * assesses a charge the moment a matching student enrols; a 'manual' structure
 * is just a saved template. Auto-assessment is idempotent per structure — a
 * re-enrolment never charges the same fee twice — and is gated by the fees
 * kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class fee_structure_manager {
    /** The fee structures table. */
    const TABLE = 'local_educheckoutsms_core_feestructures';

    /** A structure an administrator applies by hand. */
    const APPLYON_MANUAL = 'manual';

    /** A structure that assesses a charge when a student enrols. */
    const APPLYON_ENROLMENT = 'enrolment';

    /**
     * Inserts or updates a fee structure and returns its id.
     *
     * @param  \stdClass $record The fee structure fields.
     * @return int               The saved structure id.
     */
    public static function save(\stdClass $record): int {
        global $DB, $USER;

        $now = time();
        $record->timemodified = $now;
        $record->usermodified = (int) $USER->id;

        if (empty($record->id)) {
            $record->timecreated = $now;
            return (int) $DB->insert_record(self::TABLE, $record);
        }

        $DB->update_record(self::TABLE, $record);

        return (int) $record->id;
    }

    /**
     * Returns a fee structure by id, or null if it does not exist.
     *
     * @param  int             $id The structure id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns all fee structures, ordered by name.
     *
     * @return array Fee structure records keyed by id.
     */
    public static function get_all(): array {
        global $DB;

        return $DB->get_records(self::TABLE, null, 'name ASC');
    }

    /**
     * Deletes a fee structure. Charges it already assessed are unaffected.
     *
     * @param  int  $id The structure id.
     * @return void
     */
    public static function delete(int $id): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['id' => $id]);

        \local_educheckoutsms_core\event\fee_structure_deleted::create([
            'context'  => \context_system::instance(),
            'objectid' => $id,
        ])->trigger();
    }

    /**
     * Returns the enabled enrolment structures that match a course and pathway.
     *
     * A structure matches when it is enabled, applies on enrolment, and its
     * course and pathway are either unset (any) or equal to the enrolment's. An
     * unclaimed enrolment (no pathway) matches only any-pathway structures.
     *
     * @param  int         $courseid The course enrolled into.
     * @param  string|null $pathway  The enrolment's pathway, or null.
     * @return array                  Matching structure records keyed by id.
     */
    public static function get_matching_enrolment(int $courseid, ?string $pathway): array {
        global $DB;

        $select = 'applyon = :applyon AND enabled = 1 AND (courseid IS NULL OR courseid = :courseid)';
        $params = [
            'applyon'  => self::APPLYON_ENROLMENT,
            'courseid' => $courseid,
        ];
        if ($pathway !== null && $pathway !== '') {
            $select .= ' AND (pathway IS NULL OR pathway = :pathway)';
            $params['pathway'] = $pathway;
        } else {
            $select .= ' AND pathway IS NULL';
        }

        return $DB->get_records_select(self::TABLE, $select, $params, 'id ASC');
    }

    /**
     * Assesses the enrolment fee structures matching a new enrolment.
     *
     * Gated by the fees kill-switch and idempotent per structure, so it is safe
     * to call for every enrolment (including a re-enrolment). A structure's
     * duedays sets the charge's due date from the assessment time.
     *
     * @param  int         $userid   The enrolling student.
     * @param  int         $courseid The course enrolled into.
     * @param  string|null $pathway  The enrolment's pathway, or null.
     * @return void
     */
    public static function assess_for_enrolment(int $userid, int $courseid, ?string $pathway): void {
        if (!charge_manager::is_enabled()) {
            return;
        }

        $matching = self::get_matching_enrolment($courseid, $pathway);
        if (!$matching) {
            return;
        }

        // Serialise the check-and-insert against concurrent enrolment events for
        // the same student so a re-enrolment race cannot assess a fee twice. The
        // allocator's per-student lock is reused, so assessment and payment
        // allocation for one student never interleave. A missed lock (rare
        // contention) falls back to a best-effort assessment rather than
        // dropping a legitimate fee.
        $lock = allocator::acquire_user_lock($userid);
        try {
            foreach ($matching as $structure) {
                if (charge_manager::structure_charge_exists($userid, $courseid, (int) $structure->id)) {
                    continue;
                }

                // A blank duedays means no due date; 0 means due immediately.
                $duedate = $structure->duedays !== null
                    ? time() + ((int) $structure->duedays * DAYSECS)
                    : null;

                $charge = charge_manager::assess(
                    $userid,
                    (float) $structure->amount,
                    (string) ($structure->description ?? ''),
                    [
                        'pathway'        => $pathway,
                        'courseid'       => $courseid,
                        'feestructureid' => (int) $structure->id,
                        'duedate'        => $duedate,
                        'source'         => charge_manager::SOURCE_FEESTRUCTURE,
                        'usermodified'   => 0,
                    ]
                );

                // Apply any matching discount or scholarship rules to the fee
                // just assessed, so an auto-assessed charge lands already reduced.
                adjustment_manager::apply_reductions($charge);
            }
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }
}
