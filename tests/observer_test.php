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
 * Integration tests for the EduCheckout Platform enrolment observer.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core;

/**
 * Tests for the enrolment event observer.
 *
 * These drive the real Moodle enrolment events end to end so that the
 * registered observer runs exactly as it would in production.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckout_core\observer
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
            'local_educheckout_core_enrolments',
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertNotFalse($record);
        $this->assertNull($record->pathway);
        $this->assertEquals(0, (int) $record->status);

        $this->assertTrue(
            $DB->record_exists('local_educheckout_core_users', ['userid' => $user->id])
        );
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
            'local_educheckout_core_enrolments',
            'status',
            ['userid' => $userid, 'courseid' => $courseid]
        );
    }
}
