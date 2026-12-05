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
 * Conflict-free scheduling of sessions against resources.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Books sessions against a resource and guarantees no double-booking.
 *
 * A session occupies a resource for a half-open time window [start, end). Two
 * sessions on the same resource conflict when their windows overlap. book() and
 * update() take a per-resource lock, re-check for a conflict under that lock,
 * and only then write — so two concurrent bookings of the same resource cannot
 * both slip past the check. Gated by the timetabling kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class schedule_manager {
    /** The sessions table. */
    const TABLE = 'local_educheckoutsms_core_sessions';

    /** Lock factory type for serialising bookings of one resource. */
    const LOCK_TYPE = 'local_educheckoutsms_core_schedule';

    /** Seconds to wait for a resource lock before giving up. */
    const LOCK_TIMEOUT = 10;

    /** A regular teaching session. */
    const TYPE_CLASS = 'class';

    /** An examination. */
    const TYPE_EXAM = 'exam';

    /** Anything that is neither a class nor an exam. */
    const TYPE_OTHER = 'other';

    /**
     * Returns the valid session kinds.
     *
     * @return string[] The session type machine names.
     */
    public static function types(): array {
        return [self::TYPE_CLASS, self::TYPE_EXAM, self::TYPE_OTHER];
    }

    /**
     * Whether the timetabling subsystem is enabled.
     *
     * @return bool True when timetabling is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'timetabling_enabled') === '1';
    }

    /**
     * Whether a resource is already booked during a window.
     *
     * Windows are half-open [start, end): two overlap when each begins before
     * the other ends. A session that merely abuts another (one ends exactly as
     * the next begins) does not conflict.
     *
     * @param  int  $resourceid The resource being booked.
     * @param  int  $start      The window start (unix time).
     * @param  int  $end        The window end (unix time).
     * @param  int  $excludeid  A session id to ignore (the one being updated).
     * @return bool             True when the window overlaps an existing session.
     */
    public static function has_conflict(int $resourceid, int $start, int $end, int $excludeid = 0): bool {
        global $DB;

        $select = 'resourceid = :resourceid AND starttime < :endtime AND endtime > :starttime';
        $params = ['resourceid' => $resourceid, 'starttime' => $start, 'endtime' => $end];
        if ($excludeid > 0) {
            $select .= ' AND id <> :excludeid';
            $params['excludeid'] = $excludeid;
        }

        return $DB->record_exists_select(self::TABLE, $select, $params);
    }

    /**
     * Books a new session, returning its id, or 0 when it cannot be booked.
     *
     * @param  \stdClass $data The session fields (resourceid, title, starttime,
     *                         endtime, and optional courseid and notes).
     * @return int             The new session id, or 0 on an invalid window or
     *                         a conflict.
     */
    public static function book(\stdClass $data): int {
        return self::save_locked($data, 0);
    }

    /**
     * Updates an existing session, returning its id, or 0 when it cannot move.
     *
     * @param  \stdClass $data The session fields including its id.
     * @return int             The session id, or 0 on an invalid window or a
     *                         conflict with another session.
     */
    public static function update(\stdClass $data): int {
        return self::save_locked($data, (int) ($data->id ?? 0));
    }

    /**
     * Writes a session under the resource lock after a final conflict check.
     *
     * @param  \stdClass $data       The session fields.
     * @param  int       $existingid The id being updated, or 0 to insert.
     * @return int                   The session id, or 0 if not written.
     */
    private static function save_locked(\stdClass $data, int $existingid): int {
        global $DB, $USER;

        $resourceid = (int) ($data->resourceid ?? 0);
        $start = (int) ($data->starttime ?? 0);
        $end = (int) ($data->endtime ?? 0);

        // A session needs a resource and a window that ends after it starts.
        if ($resourceid <= 0 || $start <= 0 || $end <= $start) {
            return 0;
        }

        // The resource must exist and be bookable. An update may keep a session
        // on its existing resource even after that resource is retired, but a
        // new booking — or a move to a different resource — must target an
        // active one, so a retired resource takes no new work.
        $resource = resource_manager::get($resourceid);
        if (!$resource) {
            return 0;
        }
        if (empty($resource->active)) {
            $current = $existingid > 0
                ? (int) ($DB->get_field(self::TABLE, 'resourceid', ['id' => $existingid]) ?: 0)
                : 0;
            if ($current !== $resourceid) {
                return 0;
            }
        }

        $lock = self::acquire_resource_lock($resourceid);
        if (!$lock) {
            return 0;
        }

        try {
            // Re-check under the lock so two concurrent bookings cannot both pass.
            if (self::has_conflict($resourceid, $start, $end, $existingid)) {
                return 0;
            }

            $now = time();
            // A supplied, valid type wins; otherwise preserve an existing
            // session's stored type (a partial update must not declassify an
            // exam), and default a new session to class.
            if (isset($data->sessiontype) && in_array($data->sessiontype, self::types(), true)) {
                $type = $data->sessiontype;
            } else if ($existingid > 0) {
                $type = (string) ($DB->get_field(self::TABLE, 'sessiontype', ['id' => $existingid])
                    ?: self::TYPE_CLASS);
            } else {
                $type = self::TYPE_CLASS;
            }
            $record = (object) [
                'resourceid'   => $resourceid,
                'courseid'     => !empty($data->courseid) ? (int) $data->courseid : null,
                'title'        => trim((string) ($data->title ?? '')),
                'sessiontype'  => $type,
                'starttime'    => $start,
                'endtime'      => $end,
                'notes'        => (isset($data->notes) && trim((string) $data->notes) !== '')
                    ? trim((string) $data->notes)
                    : null,
                'timemodified' => $now,
                'usermodified' => (int) $USER->id,
            ];

            if ($existingid > 0) {
                $record->id = $existingid;
                $DB->update_record(self::TABLE, $record);
                return $existingid;
            }

            $record->timecreated = $now;

            return (int) $DB->insert_record(self::TABLE, $record);
        } finally {
            $lock->release();
        }
    }

    /**
     * Returns a session by id, or null if it does not exist.
     *
     * @param  int             $id The session id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns all sessions, earliest first.
     *
     * @return array Session records keyed by id.
     */
    public static function get_all(): array {
        global $DB;

        return $DB->get_records(self::TABLE, null, 'starttime ASC, id ASC');
    }

    /**
     * Returns the sessions booked against a resource, earliest first.
     *
     * @param  int   $resourceid The resource id.
     * @return array             Session records keyed by id.
     */
    public static function get_for_resource(int $resourceid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['resourceid' => $resourceid], 'starttime ASC, id ASC');
    }

    /**
     * Returns a user's sessions — those for courses they are enrolled in.
     *
     * A session with no course is site-wide scheduling, not personal, so it is
     * not part of any one user's timetable. Only active enrolments count.
     *
     * @param  int   $userid The user whose timetable to build.
     * @param  int   $from   Only return sessions ending at or after this time
     *                       (0 for all). Defaults to all.
     * @return array         Session records keyed by id, earliest first.
     */
    public static function get_for_user(int $userid, int $from = 0): array {
        global $DB;

        // Only courses the user can actually see: a hidden course the user
        // lacks viewhiddencourses for must not leak its sessions.
        $courseids = [];
        foreach (enrol_get_all_users_courses($userid, true, 'visible') as $course) {
            $visible = !empty($course->visible)
                || has_capability(
                    'moodle/course:viewhiddencourses',
                    \context_course::instance($course->id),
                    $userid
                );
            if ($visible) {
                $courseids[] = (int) $course->id;
            }
        }
        if (!$courseids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
        $select = "courseid $insql";
        if ($from > 0) {
            $select .= ' AND endtime >= :from';
            $params['from'] = $from;
        }

        return $DB->get_records_select(self::TABLE, $select, $params, 'starttime ASC, id ASC');
    }

    /**
     * Deletes a session and any attendance recorded against it.
     *
     * The attendance marks are per-learner personal data keyed to the session,
     * so they are removed first — there is no database-level cascade, and
     * leaving them behind would orphan that data.
     *
     * @param  int  $id The session id.
     * @return bool     True if a session was removed.
     */
    public static function delete(int $id): bool {
        global $DB;

        \local_educheckoutsms_core\attendance\attendance_manager::delete_for_session($id);

        $deleted = $DB->delete_records(self::TABLE, ['id' => $id]);

        \local_educheckoutsms_core\event\session_deleted::create([
            'context'  => \context_system::instance(),
            'objectid' => $id,
        ])->trigger();

        return $deleted;
    }

    /**
     * Takes the lock that serialises bookings of one resource.
     *
     * @param  int $resourceid The resource id.
     * @return \core\lock\lock|false The held lock, or false if it could not be taken.
     */
    private static function acquire_resource_lock(int $resourceid) {
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);

        return $factory->get_lock('resource_' . $resourceid, self::LOCK_TIMEOUT);
    }
}
