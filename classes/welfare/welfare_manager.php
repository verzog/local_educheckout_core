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
 * Per-learner welfare profiles for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\welfare;

/**
 * Stores and answers a learner's welfare profile.
 *
 * A welfare profile holds a learner's emergency contacts and medical, allergy,
 * and dietary needs — sensitive (special-category) personal data. Exactly one
 * profile exists per learner, keyed by userid, so a save is an upsert. Gated by
 * the welfare kill-switch; reads and writes are further restricted at the page
 * boundary by the managewelfare capability, since this is health information.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class welfare_manager {
    /** The welfare-profile table. */
    const TABLE = 'local_educheckoutsms_core_welfare';

    /**
     * The editable profile fields, in storage order.
     *
     * Excludes the id, userid, and audit columns, which the manager owns. Used
     * to copy only known fields off a submitted form and to null empty ones.
     *
     * @var string[]
     */
    const FIELDS = [
        'emergencyname',
        'emergencyphone',
        'emergencyrelation',
        'altname',
        'altphone',
        'altrelation',
        'medical',
        'allergies',
        'dietary',
        'doctorname',
        'doctorphone',
        'notes',
    ];

    /**
     * Whether the welfare subsystem is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, the welfare pages are
     * unavailable. Unset (fresh install) counts as off.
     *
     * @return bool True when welfare is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'welfare_enabled') === '1';
    }

    /**
     * Whether learners may maintain their own welfare data and documents.
     *
     * A separate opt-in (off by default) from the subsystem kill-switches, so
     * enabling the admin welfare or document surfaces never silently lets every
     * learner edit their own records. Cross-cuts both welfare profiles and the
     * document vault; each learner page combines this with its own subsystem
     * switch. This flag alone does not enable any surface.
     *
     * @return bool True when learner self-service is enabled.
     */
    public static function self_service_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'welfare_selfservice_enabled') === '1';
    }

    /**
     * Returns a learner's welfare profile, or null when none is recorded.
     *
     * @param  int            $userid The learner user id.
     * @return \stdClass|null         The profile record, or null.
     */
    public static function get(int $userid): ?\stdClass {
        global $DB;

        if ($userid <= 0) {
            return null;
        }

        $record = $DB->get_record(self::TABLE, ['userid' => $userid], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Creates or updates a learner's welfare profile.
     *
     * A single profile exists per learner, so this upserts on userid. Only the
     * known editable fields are copied off the submitted data; each is trimmed
     * and an empty value is stored as null, so a cleared field reads back as
     * "none recorded" rather than an empty string.
     *
     * @param  int       $userid The learner user id.
     * @param  \stdClass $data   The submitted profile values.
     * @return int               The welfare-profile record id, or 0 if refused.
     */
    public static function save(int $userid, \stdClass $data): int {
        global $DB, $USER;

        if ($userid <= 0) {
            return 0;
        }

        $now = time();
        $record = new \stdClass();
        foreach (self::FIELDS as $field) {
            $value = isset($data->$field) ? trim((string) $data->$field) : '';
            $record->$field = ($value === '') ? null : $value;
        }
        $record->timemodified = $now;
        $record->usermodified = (int) $USER->id;

        $existing = self::get($userid);
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record(self::TABLE, $record);
            return (int) $existing->id;
        }

        $record->userid = $userid;
        $record->timecreated = $now;

        return (int) $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Removes a learner's welfare profile.
     *
     * Used by the privacy erasure path and available for administrative
     * cleanup. A no-op when the learner has no profile.
     *
     * @param  int  $userid The learner user id.
     * @return void
     */
    public static function delete(int $userid): void {
        global $DB;

        if ($userid <= 0) {
            return;
        }

        // Security-lint: ignore S12 (privacy erasure path; the privacy subsystem audits erasure, not this helper).
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
    }
}
