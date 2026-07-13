<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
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
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\attendance;

use local_educheckout_core\timetabling\schedule_manager;

/**
 * Marks a learner present/absent/late/excused for a scheduled session.
 *
 * One mark exists per learner per session (a repeated mark updates the existing
 * row rather than adding a second), so the store always reflects the latest
 * decision. Gated by the attendance kill-switch. Deciding who is eligible to be
 * marked for a session is the caller's job; this manager only requires that the
 * session exists and the status is a known value.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class attendance_manager {
    /** The attendance table. */
    const TABLE = 'local_educheckout_core_attendance';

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
        return (string) get_config('local_educheckout_core', 'attendance_enabled') === '1';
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

        // A mark needs a real session, a learner, and a known status.
        if ($sessionid <= 0 || $userid <= 0 || !in_array($status, self::statuses(), true)) {
            return 0;
        }
        if (!$DB->record_exists(schedule_manager::TABLE, ['id' => $sessionid])) {
            return 0;
        }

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
     * Deletes a mark.
     *
     * @param  int  $id The mark id.
     * @return bool     True if a mark was removed.
     */
    public static function delete(int $id): bool {
        global $DB;

        return $DB->delete_records(self::TABLE, ['id' => $id]);
    }
}
