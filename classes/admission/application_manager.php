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

    /** File area holding an applicant's supporting documents. */
    const FILEAREA = 'application';

    /** Most supporting documents a single application may carry. */
    const MAX_FILES = 5;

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
     * Terminal statuses a decided application never moves out of.
     *
     * Once rejected or withdrawn, an application cannot regress back into the
     * live workflow; set_status() refuses any transition away from these.
     */
    const TERMINAL_STATUSES = [
        self::STATUS_REJECTED,
        self::STATUS_WITHDRAWN,
    ];

    /** Every valid workflow status; a target outside this set is rejected. */
    const ALL_STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_REVIEW,
        self::STATUS_OFFERED,
        self::STATUS_ACCEPTED,
        self::STATUS_REJECTED,
        self::STATUS_WAITLISTED,
        self::STATUS_WITHDRAWN,
    ];

    /** Lock type serialising a learner's application creation. */
    const LOCK_TYPE = 'local_educheckout_core_admissions';

    /** Seconds to wait for the per-learner application lock. */
    const LOCK_TIMEOUT = 10;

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
     * Options for the supporting-documents filemanager and its file area.
     *
     * Shared by the apply form, the pluginfile callback, and the Privacy API so
     * the same limits and accepted types govern every touch point.
     *
     * @return array The filemanager options array.
     */
    public static function filemanager_options(): array {
        global $CFG;

        return [
            'subdirs'        => 0,
            'maxfiles'       => self::MAX_FILES,
            'maxbytes'       => $CFG->maxbytes,
            'accepted_types' => ['.pdf', '.doc', '.docx', '.odt', '.rtf', '.txt', '.png', '.jpg', '.jpeg'],
        ];
    }

    /**
     * Lodges a new submitted application for a learner and course.
     *
     * The admissions kill-switch is enforced here, not only on the apply page,
     * so a disabled system cannot lodge an application through any caller. The
     * one-active-application invariant is made race-safe with a per-learner lock:
     * if a live application already exists for the course, its id is returned
     * rather than opening a duplicate.
     *
     * @param  int         $userid   The applicant.
     * @param  int         $courseid The course applied to.
     * @param  string|null $message  The applicant's supporting statement.
     * @param  string|null $pathway  The pathway the application relates to, or null.
     * @return int                   The created (or existing live) application id.
     */
    public static function create(
        int $userid,
        int $courseid,
        ?string $message = null,
        ?string $pathway = null
    ): int {
        global $DB;

        if (!self::is_enabled()) {
            throw new \moodle_exception('application_unavailable', 'local_educheckout_core');
        }

        // Serialise per learner and course so two near-simultaneous submissions
        // cannot both pass the active-application check and each insert a row.
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);
        $lock = $factory->get_lock('apply_' . $userid . '_' . $courseid, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('application_unavailable', 'local_educheckout_core');
        }

        try {
            // Re-check under the lock: an existing live application wins, so a
            // race resolves to the one already lodged rather than a duplicate.
            [$insql, $params] = $DB->get_in_or_equal(self::ACTIVE_STATUSES, SQL_PARAMS_NAMED);
            $params['userid'] = $userid;
            $params['courseid'] = $courseid;
            $existingid = $DB->get_field_select(
                self::TABLE,
                'id',
                "userid = :userid AND courseid = :courseid AND status $insql",
                $params,
                IGNORE_MULTIPLE
            );
            if ($existingid) {
                return (int) $existingid;
            }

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
        } finally {
            $lock->release();
        }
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
     * Guards the state machine: an unknown target status is refused (so a typo
     * cannot store an unlabelled status that the guards then treat as terminal),
     * and a decided application (rejected or withdrawn) never regresses back
     * into the live workflow.
     *
     * @param  int    $id     The application id.
     * @param  string $status The target status (see STATUS_* constants).
     * @return bool           True if the application was updated.
     */
    public static function set_status(int $id, string $status): bool {
        global $DB, $USER;

        if (!in_array($status, self::ALL_STATUSES, true)) {
            return false;
        }

        $app = self::get($id);
        if (!$app) {
            return false;
        }

        // A terminal application is final; it cannot move to any other status.
        if (in_array($app->status, self::TERMINAL_STATUSES, true)) {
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
