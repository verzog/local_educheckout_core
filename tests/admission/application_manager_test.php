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
 * Unit tests for the EducheckoutSMS Platform application manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\admission;

/**
 * Tests course-application storage and the admissions workflow model.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\admission\application_manager
 */
final class application_manager_test extends \advanced_testcase {
    /** @var \stdClass The applicant used across the tests. */
    private $learner;

    /** @var \stdClass The course applied to. */
    private $course;

    /**
     * Resets the database and creates a learner and a course before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Creation enforces the kill-switch, so admissions must be enabled for
        // the lodging tests; test_is_enabled_kill_switch toggles it itself.
        set_config('admissions_enabled', 1, 'local_educheckoutsms_core');
        $this->learner = $this->getDataGenerator()->create_user();
        $this->course  = $this->getDataGenerator()->create_course();
    }

    /**
     * create() lodges a submitted application stamped to the applicant.
     *
     * @return void
     */
    public function test_create_records_submitted_application(): void {
        $id = application_manager::create(
            (int) $this->learner->id,
            (int) $this->course->id,
            'Please consider me.'
        );

        $app = application_manager::get($id);
        $this->assertNotNull($app);
        $this->assertEquals($this->learner->id, (int) $app->userid);
        $this->assertEquals($this->course->id, (int) $app->courseid);
        $this->assertSame(application_manager::STATUS_SUBMITTED, $app->status);
        $this->assertSame('Please consider me.', $app->message);
        $this->assertGreaterThan(0, (int) $app->timesubmitted);
        $this->assertEquals($this->learner->id, (int) $app->usermodified);
    }

    /**
     * A blank or whitespace-only supporting statement is stored as null.
     *
     * @return void
     */
    public function test_create_blank_message_is_null(): void {
        $blank = application_manager::get(
            application_manager::create((int) $this->learner->id, (int) $this->course->id, '   ')
        );
        $this->assertNull($blank->message);

        $none = application_manager::get(
            application_manager::create((int) $this->learner->id, (int) $this->course->id, null)
        );
        $this->assertNull($none->message);
    }

    /**
     * get() returns null for an unknown id.
     *
     * @return void
     */
    public function test_get_unknown_returns_null(): void {
        $this->assertNull(application_manager::get(999999));
    }

    /**
     * get_for_user() returns only the given learner's applications.
     *
     * @return void
     */
    public function test_get_for_user_scopes_to_learner(): void {
        $other = $this->getDataGenerator()->create_course();
        application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::create((int) $this->learner->id, (int) $other->id);

        $stranger = $this->getDataGenerator()->create_user();
        application_manager::create((int) $stranger->id, (int) $this->course->id);

        $mine = application_manager::get_for_user((int) $this->learner->id);
        $this->assertCount(2, $mine);
        foreach ($mine as $app) {
            $this->assertEquals($this->learner->id, (int) $app->userid);
        }
    }

    /**
     * has_active_application() reflects live status and course scope.
     *
     * @return void
     */
    public function test_has_active_application(): void {
        $other = $this->getDataGenerator()->create_course();

        $this->assertFalse(
            application_manager::has_active_application((int) $this->learner->id, (int) $this->course->id)
        );

        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        $this->assertTrue(
            application_manager::has_active_application((int) $this->learner->id, (int) $this->course->id)
        );
        // Scoped to the course: a different course is not blocked.
        $this->assertFalse(
            application_manager::has_active_application((int) $this->learner->id, (int) $other->id)
        );

        // A terminal status no longer counts as active.
        application_manager::set_status($id, application_manager::STATUS_REJECTED);
        $this->assertFalse(
            application_manager::has_active_application((int) $this->learner->id, (int) $this->course->id)
        );
    }

    /**
     * withdraw() closes a live application and refuses a decided one.
     *
     * @return void
     */
    public function test_withdraw(): void {
        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $this->assertTrue(application_manager::withdraw($id));
        $this->assertSame(application_manager::STATUS_WITHDRAWN, application_manager::get($id)->status);

        // Already withdrawn (terminal) — a second withdraw is refused.
        $this->assertFalse(application_manager::withdraw($id));

        // A rejected application also cannot be withdrawn.
        $rejected = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::set_status($rejected, application_manager::STATUS_REJECTED);
        $this->assertFalse(application_manager::withdraw($rejected));
    }

    /**
     * A review decision alerts the applicant's linked guardians when enabled.
     *
     * @return void
     */
    public function test_review_transition_alerts_guardians(): void {
        set_config('guardians_enabled', 1, 'local_educheckoutsms_core');
        set_config('guardian_alerts_enabled', 1, 'local_educheckoutsms_core');

        $guardian = $this->getDataGenerator()->create_user();
        \local_educheckoutsms_core\guardian\guardian_manager::link(
            (int) $guardian->id,
            (int) $this->learner->id
        );

        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $sink = $this->redirectMessages();
        application_manager::review_transition($id, application_manager::STATUS_ACCEPTED);

        $alerts = array_filter(
            $sink->get_messages(),
            static fn($m) => $m->eventtype === 'guardian_alert'
        );
        $this->assertCount(1, $alerts);
        $this->assertEquals($guardian->id, (int) reset($alerts)->useridto);
    }

    /**
     * With the guardian-alerts switch off, a review decision alerts no guardian.
     *
     * @return void
     */
    public function test_review_transition_respects_guardian_alert_switch(): void {
        set_config('guardians_enabled', 1, 'local_educheckoutsms_core');
        // The guardian_alerts_enabled switch is deliberately left off here.

        $guardian = $this->getDataGenerator()->create_user();
        \local_educheckoutsms_core\guardian\guardian_manager::link(
            (int) $guardian->id,
            (int) $this->learner->id
        );

        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $sink = $this->redirectMessages();
        application_manager::review_transition($id, application_manager::STATUS_ACCEPTED);

        $alerts = array_filter(
            $sink->get_messages(),
            static fn($m) => $m->eventtype === 'guardian_alert'
        );
        $this->assertEmpty($alerts);
    }

    /**
     * set_status() updates the status and stamps the acting user.
     *
     * @return void
     */
    public function test_set_status_stamps_actor(): void {
        $reviewer = $this->getDataGenerator()->create_user();
        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $this->setUser($reviewer);
        $this->assertTrue(application_manager::set_status($id, application_manager::STATUS_REVIEW));

        $app = application_manager::get($id);
        $this->assertSame(application_manager::STATUS_REVIEW, $app->status);
        $this->assertEquals($reviewer->id, (int) $app->usermodified);

        // An unknown id updates nothing.
        $this->assertFalse(application_manager::set_status(999999, application_manager::STATUS_ACCEPTED));
    }

    /**
     * is_enabled() follows the admissions kill-switch, defaulting off.
     *
     * @return void
     */
    public function test_is_enabled_kill_switch(): void {
        set_config('admissions_enabled', 0, 'local_educheckoutsms_core');
        $this->assertFalse(application_manager::is_enabled());

        set_config('admissions_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(application_manager::is_enabled());

        set_config('admissions_enabled', 0, 'local_educheckoutsms_core');
        $this->assertFalse(application_manager::is_enabled());
    }

    /**
     * create() refuses to lodge an application while admissions are disabled.
     *
     * @return void
     */
    public function test_create_refused_when_disabled(): void {
        set_config('admissions_enabled', 0, 'local_educheckoutsms_core');

        $this->expectException(\moodle_exception::class);
        application_manager::create((int) $this->learner->id, (int) $this->course->id);
    }

    /**
     * create() is idempotent while a live application exists — no duplicate row.
     *
     * @return void
     */
    public function test_create_returns_existing_live_application(): void {
        global $DB;

        $first  = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        $second = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $this->assertSame($first, $second);
        $this->assertEquals(
            1,
            $DB->count_records(application_manager::TABLE, [
                'userid'   => $this->learner->id,
                'courseid' => $this->course->id,
            ])
        );

        // Once the live application is closed, a fresh one may be lodged again.
        application_manager::withdraw($first);
        $third = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        $this->assertNotSame($first, $third);
    }

    /**
     * set_status() rejects an unknown status and never leaves a terminal one.
     *
     * @return void
     */
    public function test_set_status_guards_state_machine(): void {
        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        // An unknown target status is refused, leaving the record unchanged.
        $this->assertFalse(application_manager::set_status($id, 'bogus'));
        $this->assertSame(application_manager::STATUS_SUBMITTED, application_manager::get($id)->status);

        // A terminal application cannot be moved back into the live workflow.
        $this->assertTrue(application_manager::set_status($id, application_manager::STATUS_REJECTED));
        $this->assertFalse(application_manager::set_status($id, application_manager::STATUS_REVIEW));
        $this->assertSame(application_manager::STATUS_REJECTED, application_manager::get($id)->status);
    }

    /**
     * filemanager_options() caps files, forbids subdirs, and forces internal copies.
     *
     * @return void
     */
    public function test_filemanager_options(): void {
        $options = application_manager::filemanager_options();

        $this->assertSame(application_manager::MAX_FILES, $options['maxfiles']);
        $this->assertSame(0, $options['subdirs']);
        $this->assertSame(FILE_INTERNAL, $options['return_types']);
        $this->assertArrayHasKey('accepted_types', $options);
    }

    /**
     * create() saves the draft's documents to the new application's file area.
     *
     * @return void
     */
    public function test_create_saves_draft_documents(): void {
        $this->setUser($this->learner);
        $draftid = $this->draft_with_file('transcript.pdf');

        $id = application_manager::create(
            (int) $this->learner->id,
            (int) $this->course->id,
            null,
            null,
            $draftid
        );

        $this->assertCount(1, $this->application_files($id));
    }

    /**
     * A race loser never overwrites the winning application's documents.
     *
     * @return void
     */
    public function test_create_race_loser_keeps_winner_documents(): void {
        $this->setUser($this->learner);

        $first = application_manager::create(
            (int) $this->learner->id,
            (int) $this->course->id,
            null,
            null,
            $this->draft_with_file('first.pdf')
        );

        // A second submission for the same learner and course resolves to the
        // existing application; its documents must be left untouched.
        $second = application_manager::create(
            (int) $this->learner->id,
            (int) $this->course->id,
            null,
            null,
            $this->draft_with_file('second.pdf')
        );

        $this->assertSame($first, $second);
        $files = $this->application_files($first);
        $this->assertCount(1, $files);
        $names = array_map(static fn($file) => $file->get_filename(), $files);
        $this->assertContains('first.pdf', $names);
        $this->assertNotContains('second.pdf', $names);
    }

    /**
     * review_transition() notifies the applicant of the decision.
     *
     * @return void
     */
    public function test_review_transition_notifies_applicant(): void {
        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        $this->setUser($this->getDataGenerator()->create_user());

        $sink = $this->redirectMessages();
        $this->assertTrue(
            application_manager::review_transition($id, application_manager::STATUS_OFFERED)
        );
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(1, $messages);
        $this->assertEquals($this->learner->id, $messages[0]->useridto);
        $this->assertSame('local_educheckoutsms_core', $messages[0]->component);
    }

    /**
     * review_transition() refuses a non-reviewer target and leaves the status.
     *
     * @return void
     */
    public function test_review_transition_rejects_non_reviewer_target(): void {
        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $this->assertFalse(
            application_manager::review_transition($id, application_manager::STATUS_WITHDRAWN)
        );
        $this->assertFalse(
            application_manager::review_transition($id, application_manager::STATUS_SUBMITTED)
        );
        $this->assertSame(
            application_manager::STATUS_SUBMITTED,
            application_manager::get($id)->status
        );
    }

    /**
     * Accepting enrols the applicant only when enrolment-on-acceptance is on.
     *
     * @return void
     */
    public function test_review_transition_enrols_on_accept(): void {
        $coursecontext = \context_course::instance($this->course->id);

        // Off by default: acceptance does not enrol.
        $off = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::review_transition($off, application_manager::STATUS_ACCEPTED);
        $this->assertFalse(is_enrolled($coursecontext, $this->learner->id));

        // With the toggle on, a fresh acceptance enrols the applicant.
        set_config('admissions_enrol_on_accept', 1, 'local_educheckoutsms_core');
        $other = $this->getDataGenerator()->create_user();
        $on = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($on, application_manager::STATUS_ACCEPTED);
        $this->assertTrue(is_enrolled($coursecontext, $other->id));
    }

    /**
     * Reversing an acceptance suspends the enrolment (reversible, not removed).
     *
     * @return void
     */
    public function test_review_transition_suspends_on_reversal(): void {
        set_config('admissions_enrol_on_accept', 1, 'local_educheckoutsms_core');
        $coursecontext = \context_course::instance($this->course->id);
        $this->setUser($this->getDataGenerator()->create_user());

        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($id, application_manager::STATUS_ACCEPTED);
        $this->assertTrue(is_enrolled($coursecontext, $this->learner->id, '', true));

        // Rejecting the accepted application suspends, but does not remove, access.
        application_manager::review_transition($id, application_manager::STATUS_REJECTED);
        $this->assertFalse(is_enrolled($coursecontext, $this->learner->id, '', true));
        $this->assertTrue(is_enrolled($coursecontext, $this->learner->id));
    }

    /**
     * Withdrawing an accepted application also suspends the enrolment.
     *
     * @return void
     */
    public function test_withdraw_suspends_enrolment(): void {
        set_config('admissions_enrol_on_accept', 1, 'local_educheckoutsms_core');
        $coursecontext = \context_course::instance($this->course->id);

        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::review_transition($id, application_manager::STATUS_ACCEPTED);
        $this->assertTrue(is_enrolled($coursecontext, $this->learner->id, '', true));

        $this->setUser($this->learner);
        application_manager::withdraw($id);
        $this->assertFalse(is_enrolled($coursecontext, $this->learner->id, '', true));
        $this->assertTrue(is_enrolled($coursecontext, $this->learner->id));
    }

    /**
     * A learner's own withdrawal raises no notification (set_status stays pure).
     *
     * @return void
     */
    public function test_withdraw_does_not_notify(): void {
        $id = application_manager::create((int) $this->learner->id, (int) $this->course->id);

        $sink = $this->redirectMessages();
        application_manager::withdraw($id);
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(0, $messages);
    }

    /**
     * set_capacity stores the capacity and clamps a negative to zero.
     *
     * @return void
     */
    public function test_capacity_storage(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertSame(0, application_manager::get_capacity((int) $this->course->id));

        application_manager::set_capacity((int) $this->course->id, 5);
        $this->assertSame(5, application_manager::get_capacity((int) $this->course->id));

        application_manager::set_capacity((int) $this->course->id, -3);
        $this->assertSame(0, application_manager::get_capacity((int) $this->course->id));
    }

    /**
     * places_taken counts both accepted applications and outstanding offers.
     *
     * @return void
     */
    public function test_places_taken_counts_accepted_and_offered(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 5);

        $accepted = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($accepted, application_manager::STATUS_ACCEPTED);

        $other = $this->getDataGenerator()->create_user();
        $offered = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($offered, application_manager::STATUS_OFFERED);

        $this->assertSame(2, application_manager::places_taken((int) $this->course->id));
    }

    /**
     * Accepting into a full course waitlists the applicant instead.
     *
     * @return void
     */
    public function test_accept_when_full_waitlists(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 1);

        $first = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($first, application_manager::STATUS_ACCEPTED);
        $this->assertSame(application_manager::STATUS_ACCEPTED, application_manager::get($first)->status);

        $other = $this->getDataGenerator()->create_user();
        $second = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($second, application_manager::STATUS_ACCEPTED);

        // The course is full, so the second acceptance becomes a waitlist entry.
        $this->assertSame(application_manager::STATUS_WAITLISTED, application_manager::get($second)->status);
    }

    /**
     * Reversing an acceptance offers the freed place to the next waitlisted.
     *
     * @return void
     */
    public function test_reversal_promotes_waitlisted(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 1);

        $accepted = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($accepted, application_manager::STATUS_ACCEPTED);

        $other = $this->getDataGenerator()->create_user();
        $waiting = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($waiting, application_manager::STATUS_ACCEPTED);
        $this->assertSame(application_manager::STATUS_WAITLISTED, application_manager::get($waiting)->status);

        // Rejecting the accepted application frees a place and offers it on.
        application_manager::review_transition($accepted, application_manager::STATUS_REJECTED);
        $this->assertSame(application_manager::STATUS_OFFERED, application_manager::get($waiting)->status);
    }

    /**
     * Raising a course's capacity promotes waitlisted applicants to offers.
     *
     * @return void
     */
    public function test_raise_capacity_promotes_waitlisted(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 1);

        $accepted = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($accepted, application_manager::STATUS_ACCEPTED);

        $other = $this->getDataGenerator()->create_user();
        $waiting = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($waiting, application_manager::STATUS_ACCEPTED);
        $this->assertSame(application_manager::STATUS_WAITLISTED, application_manager::get($waiting)->status);

        application_manager::set_capacity((int) $this->course->id, 2);
        $this->assertSame(application_manager::STATUS_OFFERED, application_manager::get($waiting)->status);
    }

    /**
     * Waitlisting a holder does not re-offer them; the next in line gets the place.
     *
     * @return void
     */
    public function test_waitlisting_holder_offers_the_next_not_itself(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 1);

        $held = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($held, application_manager::STATUS_ACCEPTED);

        $other = $this->getDataGenerator()->create_user();
        $waiting = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($waiting, application_manager::STATUS_ACCEPTED);
        $this->assertSame(application_manager::STATUS_WAITLISTED, application_manager::get($waiting)->status);

        // Demote the holder to the waitlist: it must stay waitlisted (not bounce
        // back to an offer), and the freed place goes to the other applicant.
        application_manager::review_transition($held, application_manager::STATUS_WAITLISTED);
        $this->assertSame(application_manager::STATUS_WAITLISTED, application_manager::get($held)->status);
        $this->assertSame(application_manager::STATUS_OFFERED, application_manager::get($waiting)->status);
    }

    /**
     * Removing a course's cap offers places to every waitlisted applicant.
     *
     * @return void
     */
    public function test_removing_cap_promotes_all_waitlisted(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 1);

        $accepted = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($accepted, application_manager::STATUS_ACCEPTED);

        $waiters = [];
        for ($i = 0; $i < 2; $i++) {
            $user = $this->getDataGenerator()->create_user();
            $id = application_manager::create((int) $user->id, (int) $this->course->id);
            application_manager::review_transition($id, application_manager::STATUS_ACCEPTED);
            $this->assertSame(application_manager::STATUS_WAITLISTED, application_manager::get($id)->status);
            $waiters[] = $id;
        }

        // Removing the cap (0 = unlimited) offers a place to every waitlisted.
        application_manager::set_capacity((int) $this->course->id, 0);
        foreach ($waiters as $id) {
            $this->assertSame(application_manager::STATUS_OFFERED, application_manager::get($id)->status);
        }
    }

    /**
     * An automatic promotion is stamped with no human actor, not the trigger.
     *
     * @return void
     */
    public function test_promotion_records_no_human_actor(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        application_manager::set_capacity((int) $this->course->id, 1);

        $accepted = application_manager::create((int) $this->learner->id, (int) $this->course->id);
        application_manager::review_transition($accepted, application_manager::STATUS_ACCEPTED);

        $other = $this->getDataGenerator()->create_user();
        $waiting = application_manager::create((int) $other->id, (int) $this->course->id);
        application_manager::review_transition($waiting, application_manager::STATUS_ACCEPTED);

        // The accepted learner withdraws, which triggers the promotion; the
        // promoted application must not record that learner as its actor.
        $this->setUser($this->learner);
        application_manager::withdraw($accepted);

        $promoted = application_manager::get($waiting);
        $this->assertSame(application_manager::STATUS_OFFERED, $promoted->status);
        $this->assertEquals(0, (int) $promoted->usermodified);
    }

    /**
     * Creates a user draft file area holding a single named file.
     *
     * @param  string $filename The file to place in the draft area.
     * @return int              The draft item id.
     */
    private function draft_with_file(string $filename): int {
        global $USER;

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(
            [
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea'  => 'draft',
                'itemid'    => $draftid,
                'filepath'  => '/',
                'filename'  => $filename,
            ],
            'Test document content.'
        );

        return $draftid;
    }

    /**
     * Returns the stored documents in an application's file area.
     *
     * @param  int $applicationid Application record id.
     * @return array               Stored files, excluding directories.
     */
    private function application_files(int $applicationid): array {
        return get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            application_manager::FILEAREA,
            $applicationid,
            'id',
            false
        );
    }
}
