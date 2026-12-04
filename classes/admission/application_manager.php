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
 * Course applications (admissions) for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\admission;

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
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class application_manager {
    /** The applications table. */
    const TABLE = 'local_educheckoutsms_core_applications';

    /** The per-course admissions capacity table. */
    const TABLE_CAPS = 'local_educheckoutsms_core_admissioncaps';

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

    /**
     * Statuses a reviewer may move an application to.
     *
     * Excludes the initial submitted state and the applicant-only withdrawn
     * state, so a reviewer cannot regress an application to submitted or
     * withdraw it on the applicant's behalf — even via a crafted request.
     */
    const REVIEWER_TARGET_STATUSES = [
        self::STATUS_REVIEW,
        self::STATUS_OFFERED,
        self::STATUS_ACCEPTED,
        self::STATUS_WAITLISTED,
        self::STATUS_REJECTED,
    ];

    /** Lock type serialising a learner's application creation. */
    const LOCK_TYPE = 'local_educheckoutsms_core_admissions';

    /** Lock type serialising a course's capacity/place decisions. */
    const LOCK_TYPE_CAPACITY = 'local_educheckoutsms_core_admissions_cap';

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
        return (string) get_config('local_educheckoutsms_core', 'admissions_enabled') === '1';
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

        // FILE_INTERNAL is defined in repository/lib.php (not filelib), which is
        // not guaranteed loaded when a form builds its elements; require it so the
        // constant is always defined.
        require_once($CFG->dirroot . '/repository/lib.php');

        return [
            'subdirs'        => 0,
            'maxfiles'       => self::MAX_FILES,
            'maxbytes'       => $CFG->maxbytes,
            // Store a durable internal copy: an applicant cannot attach an
            // external repository alias/link that could later become unreachable
            // for review or Privacy export.
            'return_types'   => FILE_INTERNAL,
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
     * When a draft file itemid is given, its supporting documents are saved to
     * the new application's file area under the same lock, so a race loser (which
     * receives the existing application's id) never overwrites the winner's
     * documents — only a genuine insert stores files.
     *
     * @param  int         $userid      The applicant.
     * @param  int         $courseid    The course applied to.
     * @param  string|null $message     The applicant's supporting statement.
     * @param  string|null $pathway     The pathway the application relates to, or null.
     * @param  int|null    $draftitemid Draft area with supporting documents, or null.
     * @return int                      The created (or existing live) application id.
     */
    public static function create(
        int $userid,
        int $courseid,
        ?string $message = null,
        ?string $pathway = null,
        ?int $draftitemid = null
    ): int {
        global $DB, $CFG;

        if (!self::is_enabled()) {
            throw new \moodle_exception('application_unavailable', 'local_educheckoutsms_core');
        }

        // Serialise per learner and course so two near-simultaneous submissions
        // cannot both pass the active-application check and each insert a row.
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);
        $lock = $factory->get_lock('apply_' . $userid . '_' . $courseid, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('application_unavailable', 'local_educheckoutsms_core');
        }

        try {
            // Re-check under the lock: an existing live application wins, so a
            // race resolves to the one already lodged rather than a duplicate.
            // The loser's draft documents are deliberately not saved, so the
            // winning application's documents are preserved.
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

            $applicationid = (int) $DB->insert_record(self::TABLE, $record);

            // Store the supporting documents against the new application, still
            // under the lock so the save is atomic with the insert.
            if ($draftitemid !== null) {
                require_once($CFG->libdir . '/filelib.php');
                file_save_draft_area_files(
                    $draftitemid,
                    \context_system::instance()->id,
                    'local_educheckoutsms_core',
                    self::FILEAREA,
                    $applicationid,
                    self::filemanager_options()
                );
            }

            return $applicationid;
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
        $courseid = (int) $app->courseid;

        // Serialise per course with the review decisions, so a withdrawal that
        // frees a place cannot race a concurrent acceptance on the same course.
        $lock = self::acquire_course_lock($courseid);
        try {
            // Re-read under the lock; the status may have changed since.
            $app = self::get($id);
            if (!$app || !in_array($app->status, self::ACTIVE_STATUSES, true)) {
                return false;
            }

            $wasaccepted = ($app->status === self::STATUS_ACCEPTED);
            $washolding  = self::holds_place($app->status);

            if (!self::set_status($id, self::STATUS_WITHDRAWN)) {
                return false;
            }

            // A withdrawal reverses any enrolment an earlier acceptance granted.
            if ($wasaccepted) {
                self::suspend_enrolment($app);
            }

            // Withdrawing from a held place frees one for the next in line.
            if ($washolding) {
                self::maybe_promote_from_waitlist($courseid, $id);
            }

            return true;
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Sets an application's workflow status, stamping the acting user.
     *
     * Guards the state machine: an unknown target status is refused (so a typo
     * cannot store an unlabelled status that the guards then treat as terminal),
     * and a decided application (rejected or withdrawn) never regresses back
     * into the live workflow.
     *
     * @param  int      $id      The application id.
     * @param  string   $status  The target status (see STATUS_* constants).
     * @param  int|null $actorid The acting user, or null for the current user.
     *                           Pass 0 for an automatic change with no human actor.
     * @return bool              True if the application was updated.
     */
    public static function set_status(int $id, string $status, ?int $actorid = null): bool {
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
            'usermodified' => $actorid ?? (int) $USER->id,
        ]);

        return true;
    }

    /**
     * Applies a reviewer's decision: sets the status, notifies the applicant,
     * and enrols them on acceptance.
     *
     * The single entry point the review UI uses. Only a reviewer target status
     * is accepted, so the applicant-only withdrawn state and the initial
     * submitted state cannot be set here. On a successful move the applicant is
     * notified and, when enrolment-on-acceptance is enabled, an accepted
     * application enrols the learner. The side effects never break the decision:
     * a notification or enrolment failure is logged, not thrown.
     *
     * @param  int    $id     The application id.
     * @param  string $status The target reviewer status.
     * @return bool           True if the application moved to the new status.
     */
    public static function review_transition(int $id, string $status): bool {
        if (!in_array($status, self::REVIEWER_TARGET_STATUSES, true)) {
            return false;
        }

        $application = self::get($id);
        if (!$application) {
            return false;
        }
        $courseid = (int) $application->courseid;

        // Serialise per course so two concurrent decisions cannot each pass the
        // capacity check and over-allocate the course.
        $lock = self::acquire_course_lock($courseid);
        try {
            // Re-read under the lock; another decision may have changed it.
            $application = self::get($id);
            if (!$application) {
                return false;
            }

            $wasaccepted = ($application->status === self::STATUS_ACCEPTED);
            $washolding  = self::holds_place($application->status);

            // A place-consuming decision (accept or offer) on a full course is
            // waitlisted instead of granting a place the course does not have.
            // An application already holding a place does not re-consume one, so
            // it is exempt from the check.
            $effectivestatus = $status;
            if (self::holds_place($status) && !$washolding && self::is_full($courseid)) {
                $effectivestatus = self::STATUS_WAITLISTED;
            }

            if (!self::set_status($id, $effectivestatus)) {
                return false;
            }

            // Re-read so the notification and enrolment act on the committed state.
            $application = self::get($id);
            self::notify_status_change($application);

            if ($effectivestatus === self::STATUS_ACCEPTED) {
                self::maybe_enrol_on_accept($application);
            } else if ($wasaccepted) {
                // Reversing an acceptance suspends the enrolment it granted.
                self::suspend_enrolment($application);
            }

            // A move out of a held place (accepted or offered) frees one; offer
            // it to the next waitlisted applicant. Exclude this application so a
            // holder just moved to the waitlist is not immediately re-offered.
            if ($washolding && !self::holds_place($effectivestatus)) {
                self::maybe_promote_from_waitlist($courseid, $id);
            }

            return true;
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Notifies the applicant, and any linked guardians, of a status change.
     *
     * The applicant is gated by the admissions notification setting; the
     * guardians by their own switches (see notify_guardians_of_status). Both go
     * through the messenger's communication kill-switch. Never throws: a mail
     * failure must not break a reviewer's decision.
     *
     * @param  \stdClass $application The application, at its new status.
     * @return void
     */
    private static function notify_status_change(\stdClass $application): void {
        global $DB;

        try {
            $course = $DB->get_record(
                'course',
                ['id' => $application->courseid],
                'id, fullname',
                IGNORE_MISSING
            );
            $coursename = $course
                ? format_string($course->fullname, true, ['context' => \context_system::instance()])
                : get_string('application_course_deleted', 'local_educheckoutsms_core');

            $statuskey = 'application_status_' . $application->status;
            $statuslabel = get_string_manager()->string_exists($statuskey, 'local_educheckoutsms_core')
                ? get_string($statuskey, 'local_educheckoutsms_core')
                : $application->status;

            // The applicant, unless applicant notifications are switched off.
            if ((string) get_config('local_educheckoutsms_core', 'admissions_notify_applicant') !== '0') {
                $user = \core_user::get_user($application->userid);
                if ($user) {
                    $subject = get_string('application_notify_subject', 'local_educheckoutsms_core', $coursename);
                    $body = get_string('application_notify_body', 'local_educheckoutsms_core', (object) [
                        'course' => $coursename,
                        'status' => $statuslabel,
                        'url'    => (new \moodle_url('/local/educheckoutsms_core/myapplications.php'))->out(false),
                    ]);

                    \local_educheckoutsms_core\messenger::notify_user(
                        $user,
                        'application_status',
                        $subject,
                        $body
                    );
                }
            }

            // The applicant's linked guardians, when guardian alerts are on.
            self::notify_guardians_of_status($application, $coursename, $statuslabel);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: application status notification failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Alerts a learner's linked guardians that their application status changed.
     *
     * Independent of the applicant notification: gated by the guardian portal
     * switch and the guardian-alerts switch (and, within the messenger, the
     * communication kill-switch). Each linked guardian is messaged with the
     * learner's name, the course, and the new status, linking to the portal.
     *
     * @param  \stdClass $application The application, at its new status.
     * @param  string    $coursename  The resolved course name.
     * @param  string    $statuslabel The localised status label.
     * @return void
     */
    private static function notify_guardians_of_status(
        \stdClass $application,
        string $coursename,
        string $statuslabel
    ): void {
        if (!\local_educheckoutsms_core\guardian\guardian_manager::is_enabled()) {
            return;
        }
        if ((string) get_config('local_educheckoutsms_core', 'guardian_alerts_enabled') !== '1') {
            return;
        }

        $guardians = \local_educheckoutsms_core\guardian\guardian_manager::get_guardian_users(
            (int) $application->userid
        );
        if (!$guardians) {
            return;
        }

        $learner = \core_user::get_user((int) $application->userid);
        $wardname = $learner
            ? fullname($learner)
            : get_string('guardian_user_deleted', 'local_educheckoutsms_core');

        $subject = get_string('guardian_notify_application_subject', 'local_educheckoutsms_core', $wardname);
        $body = get_string('guardian_notify_application_body', 'local_educheckoutsms_core', (object) [
            'ward'   => $wardname,
            'course' => $coursename,
            'status' => $statuslabel,
            // Deep-link to the affected ward so a multi-ward guardian lands on
            // the right learner rather than the portal's default first ward.
            'url'    => (new \moodle_url(
                '/local/educheckoutsms_core/guardian.php',
                ['learnerid' => (int) $application->userid]
            ))->out(false),
        ]);

        foreach ($guardians as $guardian) {
            \local_educheckoutsms_core\messenger::notify_user(
                $guardian,
                'guardian_alert',
                $subject,
                $body
            );
        }
    }

    /**
     * Enrols an accepted applicant into the course, when configured to.
     *
     * Opt-in via admissions_enrol_on_accept and idempotent (an already-enrolled
     * learner is left alone). Uses core manual enrolment. Never throws: an
     * enrolment failure is logged so the acceptance still stands.
     *
     * @param  \stdClass $application The accepted application.
     * @return void
     */
    private static function maybe_enrol_on_accept(\stdClass $application): void {
        global $CFG, $DB;

        if ((string) get_config('local_educheckoutsms_core', 'admissions_enrol_on_accept') !== '1') {
            return;
        }

        try {
            require_once($CFG->libdir . '/enrollib.php');

            // Manual enrolment must be enabled site-wide for the enrolment to
            // grant real course access; if it is disabled, skip rather than
            // create a phantom enrolment nobody can act on.
            if (!enrol_is_enabled('manual')) {
                return;
            }

            // Throws if the course no longer exists; caught below.
            $course = get_course($application->courseid);

            $coursecontext = \context_course::instance($course->id);
            // Only an *active* enrolment satisfies acceptance: a suspended or
            // expired one must be reactivated, so check active-only here.
            if (is_enrolled($coursecontext, $application->userid, '', true)) {
                return;
            }

            $plugin = enrol_get_plugin('manual');
            if (!$plugin) {
                return;
            }

            // Reuse the course's enabled manual instance, or add the default one.
            $instance = null;
            foreach (enrol_get_instances($course->id, true) as $candidate) {
                if ($candidate->enrol === 'manual') {
                    $instance = $candidate;
                    break;
                }
            }
            if (!$instance) {
                $instanceid = $plugin->add_default_instance($course);
                if (!$instanceid) {
                    return;
                }
                $instance = $DB->get_record('enrol', ['id' => $instanceid]);
            }

            // A disabled instance grants no access either; do not enrol into one.
            if ((int) $instance->status !== ENROL_INSTANCE_ENABLED) {
                return;
            }

            // Honour the instance's enrolment period so an accepted applicant
            // expires exactly as a manually enrolled learner would, rather than
            // gaining indefinite access.
            $timestart = time();
            $timeend = !empty($instance->enrolperiod) ? $timestart + (int) $instance->enrolperiod : 0;

            // Enrol with the manual instance's default role (typically student),
            // so the learner gains the course role, not just an empty enrolment.
            $plugin->enrol_user(
                $instance,
                $application->userid,
                $instance->roleid ?: null,
                $timestart,
                $timeend
            );
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: enrolment on acceptance failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Suspends the applicant's manual enrolment when an acceptance is reversed.
     *
     * Mirrors maybe_enrol_on_accept: only acts while enrolment-on-acceptance is
     * enabled, and suspends (never unenrols) so the move is reversible — grades
     * and records survive, and re-accepting reactivates the enrolment. Applies
     * when a reviewer moves an application off accepted (to review, offered,
     * waitlisted, or rejected) or the applicant withdraws it. Never throws.
     *
     * @param  \stdClass $application The application whose acceptance is reversed.
     * @return void
     */
    private static function suspend_enrolment(\stdClass $application): void {
        global $CFG, $DB;

        if ((string) get_config('local_educheckoutsms_core', 'admissions_enrol_on_accept') !== '1') {
            return;
        }

        try {
            require_once($CFG->libdir . '/enrollib.php');

            if (!enrol_is_enabled('manual')) {
                return;
            }

            // Throws if the course no longer exists; caught below.
            $course = get_course($application->courseid);

            $plugin = enrol_get_plugin('manual');
            if (!$plugin) {
                return;
            }

            // Suspend the learner's active enrolment on each manual instance.
            foreach (enrol_get_instances($course->id, true) as $instance) {
                if ($instance->enrol !== 'manual') {
                    continue;
                }
                // Security-lint: ignore P1 (one lookup per manual enrol instance; a course has very few).
                $userenrolment = $DB->get_record('user_enrolments', [
                    'enrolid' => $instance->id,
                    'userid'  => $application->userid,
                ]);
                if ($userenrolment && (int) $userenrolment->status === ENROL_USER_ACTIVE) {
                    $plugin->update_user_enrol($instance, $application->userid, ENROL_USER_SUSPENDED);
                }
            }
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: enrolment suspension failed: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Whether a status occupies one of a course's places.
     *
     * Both an accepted place and a pending offer hold a place, so neither can be
     * over-allocated past the capacity.
     *
     * @param  string $status A workflow status.
     * @return bool           True if the status consumes a place.
     */
    public static function holds_place(string $status): bool {
        return $status === self::STATUS_ACCEPTED || $status === self::STATUS_OFFERED;
    }

    /**
     * Returns a course's admissions capacity (0 = no cap).
     *
     * @param  int $courseid The course id.
     * @return int           The capacity, or 0 when none is set.
     */
    public static function get_capacity(int $courseid): int {
        global $DB;

        return (int) $DB->get_field(self::TABLE_CAPS, 'capacity', ['courseid' => $courseid], IGNORE_MISSING);
    }

    /**
     * Sets a course's admissions capacity and fills any freed places.
     *
     * A capacity of 0 removes the cap. Raising the capacity immediately offers
     * the newly available places to the oldest waitlisted applicants.
     *
     * @param  int $courseid The course id.
     * @param  int $capacity The maximum accepted/offered places (0 = no cap).
     * @return void
     */
    public static function set_capacity(int $courseid, int $capacity): void {
        global $DB, $USER;

        $capacity = max(0, $capacity);

        // Serialise with the place decisions, so raising a cap and a concurrent
        // acceptance cannot both promote or accept into the same freed places.
        $lock = self::acquire_course_lock($courseid);
        try {
            $now = time();
            $existing = $DB->get_record(self::TABLE_CAPS, ['courseid' => $courseid], '*', IGNORE_MISSING);
            if ($existing) {
                $DB->update_record(self::TABLE_CAPS, (object) [
                    'id'           => $existing->id,
                    'capacity'     => $capacity,
                    'timemodified' => $now,
                    'usermodified' => (int) $USER->id,
                ]);
            } else {
                $DB->insert_record(self::TABLE_CAPS, (object) [
                    'courseid'     => $courseid,
                    'capacity'     => $capacity,
                    'timemodified' => $now,
                    'usermodified' => (int) $USER->id,
                ]);
            }

            self::maybe_promote_from_waitlist($courseid);
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Counts a course's held places (accepted plus pending offers).
     *
     * @param  int $courseid The course id.
     * @return int           The number of places currently taken.
     */
    public static function places_taken(int $courseid): int {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(
            [self::STATUS_ACCEPTED, self::STATUS_OFFERED],
            SQL_PARAMS_NAMED
        );
        $params['courseid'] = $courseid;

        return $DB->count_records_select(self::TABLE, "courseid = :courseid AND status $insql", $params);
    }

    /**
     * Whether a course has reached its admissions capacity.
     *
     * @param  int $courseid The course id.
     * @return bool          True when a cap is set and every place is taken.
     */
    public static function is_full(int $courseid): bool {
        $capacity = self::get_capacity($courseid);

        return $capacity > 0 && self::places_taken($courseid) >= $capacity;
    }

    /**
     * Offers freed places to the oldest waitlisted applicants, until full.
     *
     * Called (while the course lock is held) after any event that frees a place
     * — a reversal, a withdrawal, or a capacity increase. Each promoted applicant
     * moves to an offer and is notified; a reviewer (or the applicant, later)
     * confirms it to accepted. A capacity of 0 means the course is uncapped, so
     * every waitlisted applicant is offered a place. The promotion is automatic,
     * so it is stamped with no human actor (usermodified 0) rather than the user
     * whose action happened to free the place.
     *
     * @param  int $courseid  The course id.
     * @param  int $excludeid An application id to skip (e.g. one just waitlisted).
     * @return void
     */
    private static function maybe_promote_from_waitlist(int $courseid, int $excludeid = 0): void {
        global $DB;

        $capacity = self::get_capacity($courseid);

        // For a capped course, promote until every place is taken; for an
        // uncapped course (capacity 0), promote the whole waitlist. Each
        // promotion turns a waitlisted application into an offer (which takes a
        // place), so the loop terminates when the waitlist is empty or full.
        while ($capacity <= 0 || self::places_taken($courseid) < $capacity) {
            $select = 'courseid = :courseid AND status = :status';
            $params = ['courseid' => $courseid, 'status' => self::STATUS_WAITLISTED];
            if ($excludeid > 0) {
                $select .= ' AND id <> :excludeid';
                $params['excludeid'] = $excludeid;
            }

            // Security-lint: ignore P1 (sequential promote: each offer consumes a place, so the next is re-queried live).
            $waiting = $DB->get_records_select(
                self::TABLE,
                $select,
                $params,
                'timecreated ASC, id ASC',
                'id',
                0,
                1
            );
            $next = $waiting ? reset($waiting) : null;
            if (!$next) {
                return;
            }

            // Security-lint: ignore P1 (sequential promote; preloading would break the capacity gate).
            if (!self::set_status((int) $next->id, self::STATUS_OFFERED, 0)) {
                return;
            }
            // Security-lint: ignore P1 (sequential promote; the prior offer already changed the live place count).
            self::notify_status_change(self::get((int) $next->id));
        }
    }

    /**
     * Acquires the per-course lock serialising capacity and place decisions.
     *
     * @param  int $courseid The course id.
     * @return \core\lock\lock|false The held lock, or false if it could not be taken.
     */
    private static function acquire_course_lock(int $courseid) {
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE_CAPACITY);

        return $factory->get_lock('course_' . $courseid, self::LOCK_TIMEOUT);
    }
}
