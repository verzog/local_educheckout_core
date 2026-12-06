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
 * Records and reads per-learner attendance against scheduled sessions.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\attendance;

use local_educheckoutsms_core\timetabling\schedule_manager;

/**
 * Marks a learner present/absent/late/excused for a scheduled session.
 *
 * One mark exists per learner per session (a repeated mark updates the existing
 * row rather than adding a second), so the store always reflects the latest
 * decision. A per-learner/session lock serialises the check-and-write, so two
 * concurrent register submissions cannot both insert the first mark. Gated by
 * the attendance kill-switch. Deciding who is eligible to be marked for a
 * session is the caller's job; this manager only requires that the session
 * exists and the status is a known value.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class attendance_manager {
    /** The attendance table. */
    const TABLE = 'local_educheckoutsms_core_attendance';

    /** Lock factory type for serialising marks of one learner/session. */
    const LOCK_TYPE = 'local_educheckoutsms_core_attendance';

    /** Seconds to wait for a mark lock before giving up. */
    const LOCK_TIMEOUT = 10;

    /** The learner attended. */
    const STATUS_PRESENT = 'present';

    /** The learner did not attend. */
    const STATUS_ABSENT = 'absent';

    /** The learner attended but arrived late. */
    const STATUS_LATE = 'late';

    /** The absence was authorised. */
    const STATUS_EXCUSED = 'excused';

    /**
     * Returns the valid attendance statuses.
     *
     * @return string[] The status machine names.
     */
    public static function statuses(): array {
        return [self::STATUS_PRESENT, self::STATUS_ABSENT, self::STATUS_LATE, self::STATUS_EXCUSED];
    }

    /**
     * Whether the attendance subsystem is enabled.
     *
     * @return bool True when attendance is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'attendance_enabled') === '1';
    }

    /**
     * Records or updates a learner's attendance for a session.
     *
     * A mark already held for this learner and session is updated in place, so
     * re-marking never creates a duplicate.
     *
     * @param  int         $sessionid The session being marked.
     * @param  int         $userid    The learner being marked.
     * @param  string      $status    One of the values from statuses().
     * @param  string|null $remarks   Optional free-text remark, or null for none.
     * @return int                    The mark id, or 0 when it could not be recorded.
     */
    public static function mark(int $sessionid, int $userid, string $status, ?string $remarks = null): int {
        global $DB, $USER;

        // No writes while the subsystem is switched off (CLAUDE.md §8).
        if (!self::is_enabled()) {
            return 0;
        }
        // A mark needs a real session, a learner, and a known status.
        if ($sessionid <= 0 || $userid <= 0 || !in_array($status, self::statuses(), true)) {
            return 0;
        }
        if (!$DB->record_exists(schedule_manager::TABLE, ['id' => $sessionid])) {
            return 0;
        }

        // Serialise this learner/session so two concurrent register submissions
        // cannot both pass the existence check and then both insert — which the
        // unique (sessionid, userid) index would turn into a database error
        // rather than an update.
        $lock = self::acquire_mark_lock($sessionid, $userid);
        if (!$lock) {
            return 0;
        }

        try {
            $now = time();
            $remark = ($remarks !== null && trim($remarks) !== '') ? trim($remarks) : null;

            $existing = $DB->get_record(
                self::TABLE,
                ['sessionid' => $sessionid, 'userid' => $userid],
                '*',
                IGNORE_MISSING
            );
            if ($existing) {
                $existing->status = $status;
                $existing->remarks = $remark;
                $existing->timemodified = $now;
                $existing->usermodified = (int) $USER->id;
                $DB->update_record(self::TABLE, $existing);

                return (int) $existing->id;
            }

            $record = (object) [
                'sessionid'    => $sessionid,
                'userid'       => $userid,
                'status'       => $status,
                'remarks'      => $remark,
                'timecreated'  => $now,
                'timemodified' => $now,
                'usermodified' => (int) $USER->id,
            ];

            return (int) $DB->insert_record(self::TABLE, $record);
        } finally {
            $lock->release();
        }
    }

    /**
     * Returns a mark by id, or null if it does not exist.
     *
     * @param  int             $id The mark id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns a learner's mark for a session, or null if unmarked.
     *
     * @param  int             $sessionid The session id.
     * @param  int             $userid    The learner id.
     * @return \stdClass|null              The record, or null.
     */
    public static function get_mark(int $sessionid, int $userid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(
            self::TABLE,
            ['sessionid' => $sessionid, 'userid' => $userid],
            '*',
            IGNORE_MISSING
        );

        return $record ?: null;
    }

    /**
     * Returns the marks recorded for a session, keyed by learner id.
     *
     * At most one mark exists per learner (enforced by a unique index), so
     * keying by userid is unambiguous and convenient for the marking UI.
     *
     * @param  int   $sessionid The session id.
     * @return array            Mark records keyed by userid.
     */
    public static function get_for_session(int $sessionid): array {
        global $DB;

        $byuser = [];
        foreach ($DB->get_records(self::TABLE, ['sessionid' => $sessionid]) as $record) {
            $byuser[(int) $record->userid] = $record;
        }

        return $byuser;
    }

    /**
     * Returns a learner's attendance marks with their session details.
     *
     * Each row carries the mark (status, remarks) joined to its session (title,
     * window, type), most recent session first — the shape the learner and
     * guardian attendance views render.
     *
     * @param  int   $userid The learner whose attendance to read.
     * @return array         Rows keyed by mark id, latest session first.
     */
    public static function get_for_learner(int $userid): array {
        global $DB;

        $sql = "SELECT a.id, a.sessionid, a.status, a.remarks, a.timemodified,
                       s.title, s.starttime, s.endtime, s.courseid, s.sessiontype
                  FROM {" . self::TABLE . "} a
                  JOIN {" . schedule_manager::TABLE . "} s ON s.id = a.sessionid
                 WHERE a.userid = :userid
              ORDER BY s.starttime DESC, s.id DESC";

        return $DB->get_records_sql($sql, ['userid' => $userid]);
    }

    /**
     * Returns the learners who can be marked for a course, keyed by user id.
     *
     * These are the actively-enrolled users holding a gradebook (learner) role —
     * the population the grade book treats as students — carrying the name
     * fields fullname() needs. Teachers and other non-learner roles are
     * excluded, and a course with no id (or one since deleted) yields none. This
     * deliberately avoids get_gradable_users(), which routes through the grade
     * export/regrade path and can throw when a course needs regrading.
     *
     * @param  int   $courseid The course to roster.
     * @return array           User records keyed by user id.
     */
    public static function get_course_learners(int $courseid): array {
        global $CFG, $DB;

        if ($courseid <= 0 || !$DB->record_exists('course', ['id' => $courseid])) {
            return [];
        }

        $context = \context_course::instance($courseid);
        $namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
        $active = get_enrolled_users($context, '', 0, 'u.id' . $namefields, null, 0, 0, true);
        $graders = get_role_users(explode(',', $CFG->gradebookroles), $context, false, 'u.id');

        $learners = [];
        foreach ($active as $userid => $user) {
            if (isset($graders[(int) $userid])) {
                $learners[(int) $userid] = $user;
            }
        }

        return $learners;
    }

    /**
     * Summarises a course's attendance, one row per learner.
     *
     * For each learner on the course roster, tallies their marks across the
     * course's sessions by status and derives an attendance rate — present and
     * late both count as physically attended, over the marks actually recorded.
     * The rate is null while the learner has no marks yet.
     *
     * @param  int   $courseid The course to summarise.
     * @return array           Summary rows keyed by user id.
     */
    public static function course_summary(int $courseid): array {
        global $DB;

        $learners = self::get_course_learners($courseid);
        if (!$learners) {
            return [];
        }

        // Tally marks by learner and status across the course's sessions.
        $sql = "SELECT a.userid, a.status, COUNT(*) AS tally
                  FROM {" . self::TABLE . "} a
                  JOIN {" . schedule_manager::TABLE . "} s ON s.id = a.sessionid
                 WHERE s.courseid = :courseid
              GROUP BY a.userid, a.status";
        $tallies = [];
        $rs = $DB->get_recordset_sql($sql, ['courseid' => $courseid]);
        foreach ($rs as $row) {
            $tallies[(int) $row->userid][$row->status] = (int) $row->tally;
        }
        $rs->close();

        $summary = [];
        foreach ($learners as $userid => $user) {
            $counts = $tallies[$userid] ?? [];
            $present = $counts[self::STATUS_PRESENT] ?? 0;
            $absent = $counts[self::STATUS_ABSENT] ?? 0;
            $late = $counts[self::STATUS_LATE] ?? 0;
            $excused = $counts[self::STATUS_EXCUSED] ?? 0;
            $marked = $present + $absent + $late + $excused;

            $summary[$userid] = (object) [
                'user'    => $user,
                'present' => $present,
                'absent'  => $absent,
                'late'    => $late,
                'excused' => $excused,
                'marked'  => $marked,
                'rate'    => $marked > 0 ? (int) round((($present + $late) / $marked) * 100) : null,
            ];
        }

        return $summary;
    }

    /**
     * Deletes a mark and any guardian absence alert about it.
     *
     * @param  int  $id The mark id.
     * @return bool     True if a mark was removed.
     */
    public static function delete(int $id): bool {
        global $DB;

        // Remove alerts about this mark first so none dangle at a deleted mark.
        absence_notifier::delete_for_marks([$id]);

        $deleted = $DB->delete_records(self::TABLE, ['id' => $id]);

        \local_educheckoutsms_core\event\attendance_mark_deleted::create([
            'context'  => \context_system::instance(),
            'objectid' => $id,
        ])->trigger();

        return $deleted;
    }

    /**
     * Removes every attendance mark for a session, and their absence alerts.
     *
     * Called when a session is deleted so its per-learner marks — and any
     * guardian absence alerts about them — do not linger as orphaned personal
     * data (there is no database-level cascade).
     *
     * @param  int  $sessionid The session whose marks to remove.
     * @return bool            True if the delete ran.
     */
    public static function delete_for_session(int $sessionid): bool {
        global $DB;

        $markids = $DB->get_fieldset_select(self::TABLE, 'id', 'sessionid = ?', [$sessionid]);
        absence_notifier::delete_for_marks($markids);

        // Security-lint: ignore S12 (cascade from session deletion; schedule_manager::delete triggers session_deleted).
        return $DB->delete_records(self::TABLE, ['sessionid' => $sessionid]);
    }

    /**
     * Takes the lock that serialises marks of one learner/session.
     *
     * @param  int $sessionid The session id.
     * @param  int $userid    The learner id.
     * @return \core\lock\lock|false The held lock, or false if it could not be taken.
     */
    private static function acquire_mark_lock(int $sessionid, int $userid) {
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);

        return $factory->get_lock('mark_' . $sessionid . '_' . $userid, self::LOCK_TIMEOUT);
    }
}
