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
 * Course applications (admissions) for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\admission;

/**
 * Records course applications and moves them through the admissions workflow.
 *
 * An application is a learner's request to enrol in a course. It is created
 * submitted, then a reviewer moves it through the workflow (under review, an
 * offer, accepted or rejected, or waitlisted); the applicant may withdraw it
 * while it is still active. Only one active application per learner and course
 * is allowed, so a double submission cannot open two. Gated by the admissions
 * kill-switch.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class application_manager {
    /** The applications table. */
    const TABLE = 'local_educheckout_core_applications';

    /** Submitted by the applicant, awaiting review. */
    const STATUS_SUBMITTED = 'submitted';

    /** Being assessed by a reviewer. */
    const STATUS_REVIEW = 'review';

    /** An offer of a place has been made. */
    const STATUS_OFFERED = 'offered';

    /** The applicant has a confirmed place. */
    const STATUS_ACCEPTED = 'accepted';

    /** Declined by a reviewer. */
    const STATUS_REJECTED = 'rejected';

    /** Held on a waitlist pending a place. */
    const STATUS_WAITLISTED = 'waitlisted';

    /** Withdrawn by the applicant. */
    const STATUS_WITHDRAWN = 'withdrawn';

    /**
     * Statuses in which an application is still live.
     *
     * Used to block a duplicate application and to decide what an applicant may
     * still withdraw. Rejected and withdrawn are terminal and excluded.
     */
    const ACTIVE_STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_REVIEW,
        self::STATUS_OFFERED,
        self::STATUS_ACCEPTED,
        self::STATUS_WAITLISTED,
    ];

    /**
     * Whether the admissions subsystem is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, no application can be lodged.
     * Unset counts as off.
     *
     * @return bool True when admissions are enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckout_core', 'admissions_enabled') === '1';
    }

    /**
     * Lodges a new submitted application for a learner and course.
     *
     * @param  int         $userid   The applicant.
     * @param  int         $courseid The course applied to.
     * @param  string|null $message  The applicant's supporting statement.
     * @param  string|null $pathway  The pathway the application relates to, or null.
     * @return int                   The created application id.
     */
    public static function create(
        int $userid,
        int $courseid,
        ?string $message = null,
        ?string $pathway = null
    ): int {
        global $DB;

        $now = time();
        $record = (object) [
            'userid'        => $userid,
            'courseid'      => $courseid,
            'pathway'       => $pathway,
            'status'        => self::STATUS_SUBMITTED,
            'message'       => ($message !== null && trim($message) !== '') ? $message : null,
            'timecreated'   => $now,
            'timemodified'  => $now,
            'timesubmitted' => $now,
            'usermodified'  => $userid,
        ];

        return (int) $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Returns an application by id, or null if it does not exist.
     *
     * @param  int             $id The application id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns a learner's applications, newest first.
     *
     * @param  int   $userid The applicant id.
     * @return array          Application records keyed by id, newest first.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC');
    }

    /**
     * Whether the learner already has a live application for this course.
     *
     * @param  int  $userid   The applicant id.
     * @param  int  $courseid The course id.
     * @return bool           True when an active application exists.
     */
    public static function has_active_application(int $userid, int $courseid): bool {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(self::ACTIVE_STATUSES, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $params['courseid'] = $courseid;

        return $DB->record_exists_select(
            self::TABLE,
            "userid = :userid AND courseid = :courseid AND status $insql",
            $params
        );
    }

    /**
     * Withdraws an active application on the applicant's behalf.
     *
     * Only a still-live application can be withdrawn, so a decided one is never
     * regressed. The caller is responsible for confirming ownership.
     *
     * @param  int  $id The application id.
     * @return bool     True if the application moved to withdrawn.
     */
    public static function withdraw(int $id): bool {
        $app = self::get($id);
        if (!$app || !in_array($app->status, self::ACTIVE_STATUSES, true)) {
            return false;
        }

        return self::set_status($id, self::STATUS_WITHDRAWN);
    }

    /**
     * Sets an application's workflow status, stamping the acting user.
     *
     * @param  int    $id     The application id.
     * @param  string $status The target status (see STATUS_* constants).
     * @return bool           True if the application was updated.
     */
    public static function set_status(int $id, string $status): bool {
        global $DB, $USER;

        if (!self::get($id)) {
            return false;
        }

        $DB->update_record(self::TABLE, (object) [
            'id'           => $id,
            'status'       => $status,
            'timemodified' => time(),
            'usermodified' => (int) $USER->id,
        ]);

        return true;
    }
}
