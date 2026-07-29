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
 * Extended user identity manager for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Owns reads and writes to the extended user identity table.
 *
 * One row in mdl_local_educheckoutsms_core_users exists per Moodle user who has
 * interacted with EducheckoutSMS Platform. The row carries the user's originating
 * pathway (the first pathway that ever claimed an enrolment or purchase for
 * that user) plus timestamps. Pathway plugins store their own sector-specific
 * fields (USI, CHESSN, member type, and so on) in their own tables — this
 * table holds only the shared, pathway-agnostic identity envelope.
 *
 * Originating-pathway semantics:
 *   ensure_record() records the pathway on first touch and never overwrites a
 *   value that has already been set. To deliberately change the stored
 *   pathway, call set_pathway(), which overwrites.
 *
 * Usage examples:
 *   // Make sure the user has an identity record (called from the observer):
 *   user_manager::ensure_record($userid, 'vet');
 *
 *   // Read the originating pathway:
 *   $pathway = user_manager::get_pathway($userid);
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class user_manager
{
    /** Name of the database table that backs this manager. */
    const TABLE = 'local_educheckoutsms_core_users';

    // Public API.

    /**
     * Ensures an identity record exists for the given user, creating one if needed.
     *
     * If a record already exists and a pathway is supplied, the pathway is
     * filled in only when the record does not already carry one (first touch
     * wins — an existing originating pathway is never overwritten here).
     *
     * @param  int         $userid  Moodle user ID.
     * @param  string|null $pathway Originating pathway machine name, or null if unknown.
     * @return int                  The id of the identity record.
     */
    public static function ensure_record(int $userid, ?string $pathway = null): int {
        global $DB;

        $now = time();

        $existing = $DB->get_record(
            self::TABLE,
            ['userid' => $userid],
            '*',
            IGNORE_MISSING
        );

        if ($existing) {
            // First-touch pathway: fill it only when one was supplied and the
            // record does not already carry an originating pathway.
            if ($pathway !== null && empty($existing->pathway)) {
                $DB->update_record(self::TABLE, (object) [
                    'id'           => $existing->id,
                    'pathway'      => $pathway,
                    'timemodified' => $now,
                ]);
            }

            return (int) $existing->id;
        }

        // No record yet — create one.
        return (int) $DB->insert_record(self::TABLE, (object) [
            'userid'       => $userid,
            'pathway'      => $pathway,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Returns the identity record for a user, or null if none exists.
     *
     * @param  int             $userid Moodle user ID.
     * @return \stdClass|null          The identity record, or null.
     */
    public static function get_record(int $userid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(
            self::TABLE,
            ['userid' => $userid],
            '*',
            IGNORE_MISSING
        );

        return $record ?: null;
    }

    /**
     * Returns the originating pathway for a user, or null if none is set.
     *
     * @param  int         $userid Moodle user ID.
     * @return string|null         Pathway machine name, or null.
     */
    public static function get_pathway(int $userid): ?string {
        $record = self::get_record($userid);

        if ($record === null || empty($record->pathway)) {
            return null;
        }

        return $record->pathway;
    }

    /**
     * Sets the originating pathway for a user, overwriting any existing value.
     *
     * Creates the identity record first if it does not yet exist. Unlike
     * ensure_record(), this setter deliberately overwrites — use it only when
     * an explicit pathway reassignment is intended.
     *
     * @param  int         $userid  Moodle user ID.
     * @param  string|null $pathway Pathway machine name, or null to clear.
     * @return bool                 True on success.
     */
    public static function set_pathway(int $userid, ?string $pathway): bool {
        global $DB;

        self::ensure_record($userid);

        $record = self::get_record($userid);

        if ($record === null) {
            return false;
        }

        return $DB->update_record(self::TABLE, (object) [
            'id'           => $record->id,
            'pathway'      => $pathway,
            'timemodified' => time(),
        ]);
    }
}
