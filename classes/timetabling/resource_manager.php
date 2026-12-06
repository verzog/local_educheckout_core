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
 * Bookable timetabling resources for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Stores and administers the resources a schedule can book.
 *
 * A resource is a room, a piece of equipment, a faculty member, or anything
 * else a scheduled session consumes. This manager is the CRUD layer; a later
 * schedule manager books these resources and enforces conflict-free timing.
 * Resources are shared configuration, so only the authoring reference is
 * per-user. Gated by the timetabling kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class resource_manager {
    /** The resources table. */
    const TABLE = 'local_educheckoutsms_core_resources';

    /** A physical space that holds a session. */
    const TYPE_ROOM = 'room';

    /** A bookable piece of equipment. */
    const TYPE_EQUIPMENT = 'equipment';

    /** A staff member whose time a session consumes. */
    const TYPE_FACULTY = 'faculty';

    /** Anything that does not fit the other kinds. */
    const TYPE_OTHER = 'other';

    /**
     * Whether the timetabling subsystem is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, the timetabling pages are
     * unavailable. Unset counts as off.
     *
     * @return bool True when timetabling is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'timetabling_enabled') === '1';
    }

    /**
     * Returns the valid resource kinds.
     *
     * @return string[] The resource type machine names.
     */
    public static function types(): array {
        return [self::TYPE_ROOM, self::TYPE_EQUIPMENT, self::TYPE_FACULTY, self::TYPE_OTHER];
    }

    /**
     * Creates or updates a resource, returning its id.
     *
     * An unknown type is coerced to "other" so a bad value never lands in the
     * store. A blank capacity or location is stored as null.
     *
     * @param  \stdClass $data The resource fields (id when updating).
     * @return int             The saved resource id.
     */
    public static function save(\stdClass $data): int {
        global $DB, $USER;

        $now = time();
        $type = in_array($data->type ?? '', self::types(), true) ? $data->type : self::TYPE_OTHER;
        // Blank stays null (unspecified); an explicit number — including 0 — is
        // kept, so a stored 0 stays distinct from "not specified".
        $capacity = (isset($data->capacity) && trim((string) $data->capacity) !== '')
            ? (int) $data->capacity
            : null;
        $location = (isset($data->location) && trim((string) $data->location) !== '')
            ? trim((string) $data->location)
            : null;

        $record = (object) [
            'type'         => $type,
            'name'         => trim((string) ($data->name ?? '')),
            'capacity'     => $capacity,
            'location'     => $location,
            // Default to bookable when active is not supplied (e.g. an API
            // caller giving only type/name), matching the table/form default.
            'active'       => !isset($data->active) ? 1 : (empty($data->active) ? 0 : 1),
            'timemodified' => $now,
            'usermodified' => (int) $USER->id,
        ];

        if (!empty($data->id)) {
            $record->id = (int) $data->id;
            $DB->update_record(self::TABLE, $record);
            return $record->id;
        }

        $record->timecreated = $now;

        return (int) $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Returns a resource by id, or null if it does not exist.
     *
     * @param  int             $id The resource id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns resources, ordered by type then name.
     *
     * @param  bool  $activeonly Whether to return only bookable resources.
     * @return array             Resource records keyed by id.
     */
    public static function get_all(bool $activeonly = false): array {
        global $DB;

        $conditions = $activeonly ? ['active' => 1] : [];

        return $DB->get_records(self::TABLE, $conditions, 'type ASC, name ASC');
    }

    /**
     * Deletes a resource.
     *
     * @param  int  $id The resource id.
     * @return bool     True if a resource was removed.
     */
    public static function delete(int $id): bool {
        global $DB;

        $deleted = $DB->delete_records(self::TABLE, ['id' => $id]);

        \local_educheckoutsms_core\event\resource_deleted::create([
            'context'  => \context_system::instance(),
            'objectid' => $id,
        ])->trigger();

        return $deleted;
    }
}
