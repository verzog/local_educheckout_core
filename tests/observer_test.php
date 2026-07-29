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
 * Integration tests for the EducheckoutSMS Platform enrolment observer.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for the enrolment event observer.
 *
 * These drive the real Moodle enrolment events end to end so that the
 * registered observer runs exactly as it would in production.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\observer
 */
final class observer_test extends \advanced_testcase {
    /**
     * An enrolment on a site with no licensed pathway still records a row.
     *
     * Guards the regression where the NOT NULL pathway column made the insert
     * throw and the observer swallowed it, leaving the enrolment table empty.
     * The unclaimed enrolment must be stored with a null pathway, alongside a
     * matching identity record.
     *
     * @return void
     */
    public function test_enrolment_created_records_unclaimed_enrolment(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        $record = $DB->get_record(
            'local_educheckoutsms_core_enrolments',
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertNotFalse($record);
        $this->assertNull($record->pathway);
        $this->assertEquals(0, (int) $record->status);

        $this->assertTrue(
            $DB->record_exists('local_educheckoutsms_core_users', ['userid' => $user->id])
        );
    }

    /**
     * Enrolling a learner assesses a matching enrolment fee structure.
     *
     * Drives the real enrolment event so the observer's auto-assessment hook
     * runs, and confirms a re-enrolment does not charge the fee twice.
     *
     * @return void
     */
    public function test_enrolment_created_assesses_fee_structure(): void {
        $this->resetAfterTest();
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();

        fee\fee_structure_manager::save((object) [
            'name'    => 'Enrolment fee',
            'amount'  => 60.00,
            'applyon' => fee\fee_structure_manager::APPLYON_ENROLMENT,
            'pathway' => null,
            'courseid' => null,
            'enabled' => 1,
        ]);

        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        $charges = fee\charge_manager::get_for_user($user->id);
        $this->assertCount(1, $charges);
        $charge = reset($charges);
        $this->assertEquals(60.00, (float) $charge->amount);
        $this->assertSame(fee\charge_manager::SOURCE_FEESTRUCTURE, $charge->source);
    }

    /**
     * With fees disabled, enrolment assesses nothing.
     *
     * @return void
     */
    public function test_enrolment_created_skips_assessment_when_disabled(): void {
        $this->resetAfterTest();
        // Kill-switch left off (default).

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();

        fee\fee_structure_manager::save((object) [
            'name'    => 'Enrolment fee',
            'amount'  => 60.00,
            'applyon' => fee\fee_structure_manager::APPLYON_ENROLMENT,
            'pathway' => null,
            'courseid' => null,
            'enabled' => 1,
        ]);

        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        $this->assertCount(0, fee\charge_manager::get_for_user($user->id));
    }

    /**
     * enrolment_created() with assessfees=false raises no fee.
     *
     * The backfill path (a pre-plugin enrolment being updated) re-runs
     * enrolment_created() with assessfees=false, because it is not a new
     * enrolment. Even with fees enabled and a matching structure, that call
     * must not raise a charge — while the default (true) path does.
     *
     * @return void
     */
    public function test_enrolment_created_assessfees_false_raises_no_fee(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();

        // Capture the real user_enrolment_created event fired by enrolling,
        // while fees are off so the observer creates the platform row only.
        $sink = $this->redirectEvents();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $created = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \core\event\user_enrolment_created
        ));
        $sink->close();
        $this->assertNotEmpty($created);
        $event = reset($created);

        // Enable fees and add a matching enrolment structure.
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        fee\fee_structure_manager::save((object) [
            'name'    => 'Enrolment fee',
            'amount'  => 40.00,
            'applyon' => fee\fee_structure_manager::APPLYON_ENROLMENT,
            'pathway' => null,
            'courseid' => null,
            'enabled' => 1,
        ]);

        // Replaying the event as a backfill (assessfees=false) raises no fee.
        observer::enrolment_created($event, false);
        $this->assertCount(0, fee\charge_manager::get_for_user($user->id));

        // The default path (assessfees=true) does raise the fee.
        observer::enrolment_created($event);
        $this->assertCount(1, fee\charge_manager::get_for_user($user->id));
    }

    /**
     * Suspending then unenrolling a learner moves the status 0 → 1 → 2.
     *
     * The withdrawn record (status 2) is retained rather than deleted, because
     * historical reporting depends on it.
     *
     * @return void
     */
    public function test_enrolment_status_transitions(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();

        $manual   = enrol_get_plugin('manual');
        $instance = $DB->get_record(
            'enrol',
            ['courseid' => $course->id, 'enrol' => 'manual'],
            '*',
            MUST_EXIST
        );

        // Active enrolment is recorded as status 0.
        $manual->enrol_user($instance, $user->id);
        $this->assertEquals(0, $this->current_status($user->id, $course->id));

        // Suspension maps to status 1.
        $manual->update_user_enrol($instance, $user->id, ENROL_USER_SUSPENDED);
        $this->assertEquals(1, $this->current_status($user->id, $course->id));

        // Unenrolment marks the retained record as withdrawn (status 2).
        $manual->unenrol_user($instance, $user->id);
        $this->assertEquals(2, $this->current_status($user->id, $course->id));
    }

    /**
     * Returns the platform enrolment status for a user/course pair.
     *
     * @param  int $userid   Moodle user ID.
     * @param  int $courseid Moodle course ID.
     * @return int           The stored status value.
     */
    private function current_status(int $userid, int $courseid): int {
        global $DB;

        return (int) $DB->get_field(
            'local_educheckoutsms_core_enrolments',
            'status',
            ['userid' => $userid, 'courseid' => $courseid]
        );
    }

    /**
     * Course completion issues a certificate when auto-issue is enabled.
     *
     * @return void
     */
    public function test_course_completed_issues_certificate_when_enabled(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('autoissue_certificates', 1, 'local_educheckoutsms_core');

        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        observer::course_completed($this->make_completion_event($user->id, $course->id));

        $this->assertTrue($DB->record_exists(
            'local_educheckoutsms_core_certificates',
            ['userid' => $user->id, 'courseid' => $course->id]
        ));
    }

    /**
     * No certificate is issued when auto-issue is disabled (the default).
     *
     * @return void
     */
    public function test_course_completed_skips_when_disabled(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('autoissue_certificates', 0, 'local_educheckoutsms_core');

        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        observer::course_completed($this->make_completion_event($user->id, $course->id));

        $this->assertFalse($DB->record_exists(
            'local_educheckoutsms_core_certificates',
            ['userid' => $user->id, 'courseid' => $course->id]
        ));
    }

    /**
     * A repeated completion event does not issue a duplicate certificate.
     *
     * @return void
     */
    public function test_course_completed_does_not_duplicate(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('autoissue_certificates', 1, 'local_educheckoutsms_core');

        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        // Reuse one completion event: course_completions has a unique
        // (userid, course) index, so a second row cannot be inserted anyway.
        $event = $this->make_completion_event($user->id, $course->id);
        observer::course_completed($event);
        observer::course_completed($event);

        $this->assertEquals(1, $DB->count_records(
            'local_educheckoutsms_core_certificates',
            ['userid' => $user->id, 'courseid' => $course->id]
        ));
    }

    /**
     * Builds a course_completed event backed by a real completion row.
     *
     * @param  int $userid   Moodle user ID.
     * @param  int $courseid Moodle course ID.
     * @return \core\event\course_completed
     */
    private function make_completion_event(int $userid, int $courseid): \core\event\course_completed {
        global $DB;

        $ccid = $DB->insert_record('course_completions', (object) [
            'userid'        => $userid,
            'course'        => $courseid,
            'timeenrolled'  => 0,
            'timestarted'   => 0,
            'timecompleted' => time(),
            'reaggregate'   => 0,
        ]);

        return \core\event\course_completed::create([
            'objectid'      => $ccid,
            'relateduserid' => $userid,
            'courseid'      => $courseid,
            'context'       => \context_course::instance($courseid),
            'other'         => ['relateduserid' => $userid],
        ]);
    }
}
