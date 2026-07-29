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
 * Unit tests for the EducheckoutSMS Platform analytics aggregator.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\analytics;

use local_educheckoutsms_core\attendance\attendance_manager;
use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;

/**
 * Tests the cross-domain metrics derived from the platform's tables.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\analytics\analytics_manager
 */
final class analytics_manager_test extends \advanced_testcase {
    /**
     * Resets the database and enables the source subsystems.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('attendance_enabled', 1, 'local_educheckoutsms_core');
        set_config('fees_enabled', 1, 'local_educheckoutsms_core');
    }

    /**
     * attendance_breakdown() tallies every status and derives the rate.
     *
     * @return void
     */
    public function test_attendance_breakdown(): void {
        $room = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $base = 1600000000;
        $sessionid = schedule_manager::book((object) [
            'resourceid' => $room,
            'title'      => 'Lesson',
            'starttime'  => $base,
            'endtime'    => $base + HOURSECS,
        ]);

        foreach (
            [
                attendance_manager::STATUS_PRESENT,
                attendance_manager::STATUS_ABSENT,
                attendance_manager::STATUS_LATE,
                attendance_manager::STATUS_EXCUSED,
            ] as $status
        ) {
            $user = $this->getDataGenerator()->create_user();
            attendance_manager::mark($sessionid, (int) $user->id, $status);
        }

        $breakdown = analytics_manager::attendance_breakdown();
        $this->assertSame(1, $breakdown->present);
        $this->assertSame(1, $breakdown->absent);
        $this->assertSame(1, $breakdown->late);
        $this->assertSame(1, $breakdown->excused);
        $this->assertSame(4, $breakdown->marked);
        // Present and late attended: (1 + 1) / 4 = 50%.
        $this->assertSame(50, $breakdown->rate);
    }

    /**
     * With nothing marked, the attendance rate is null, not a divide-by-zero.
     *
     * @return void
     */
    public function test_attendance_breakdown_empty(): void {
        $breakdown = analytics_manager::attendance_breakdown();
        $this->assertSame(0, $breakdown->marked);
        $this->assertNull($breakdown->rate);
    }

    /**
     * arrears() sums outstanding balances net of allocations across learners.
     *
     * @return void
     */
    public function test_arrears(): void {
        global $DB;

        $alice = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();

        $chargea = charge_manager::assess((int) $alice->id, 50.0, 'Course fee');
        charge_manager::assess((int) $bob->id, 30.0, 'Course fee');

        // A 20.00 payment allocated to Alice's charge leaves her owing 30.00.
        $DB->insert_record('local_educheckoutsms_core_allocations', (object) [
            'paymentid'   => 0,
            'chargeid'    => $chargea->id,
            'amount'      => 20.0,
            'timecreated' => time(),
        ]);

        $arrears = analytics_manager::arrears();
        $this->assertSame(2, $arrears->learners);
        $this->assertSame(60.0, $arrears->outstanding);
    }

    /**
     * active_enrolments() counts only the active (status 0) envelope rows.
     *
     * @return void
     */
    public function test_active_enrolments(): void {
        global $DB;

        $now = time();
        foreach ([0, 0, 1] as $status) {
            $user = $this->getDataGenerator()->create_user();
            $course = $this->getDataGenerator()->create_course();
            $DB->insert_record('local_educheckoutsms_core_enrolments', (object) [
                'userid'       => $user->id,
                'courseid'     => $course->id,
                'pathway'      => null,
                'status'       => $status,
                'timecreated'  => $now,
                'timemodified' => $now,
            ]);
        }

        $this->assertSame(2, analytics_manager::active_enrolments());
    }

    /**
     * attendance_trend() reports this month's rate and leaves empty months null.
     *
     * @return void
     */
    public function test_attendance_trend(): void {
        $room = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $start = time();
        $sessionid = schedule_manager::book((object) [
            'resourceid' => $room,
            'title'      => 'Lesson',
            'starttime'  => $start,
            'endtime'    => $start + HOURSECS,
        ]);
        foreach (
            [
                attendance_manager::STATUS_PRESENT,
                attendance_manager::STATUS_LATE,
                attendance_manager::STATUS_ABSENT,
            ] as $status
        ) {
            $user = $this->getDataGenerator()->create_user();
            attendance_manager::mark($sessionid, (int) $user->id, $status);
        }

        $trend = analytics_manager::attendance_trend();
        $this->assertCount(6, $trend);
        // The current month is the newest (last) bucket, where the marks land.
        $keys = array_keys($trend);
        $thismonth = end($keys);
        // Present and late attended: round((2 / 3) * 100) = 67.
        $this->assertSame(67, $trend[$thismonth]);
        // Only the current month has any marks; the rest are null.
        $nonnull = array_filter($trend, static fn($rate) => $rate !== null);
        $this->assertSame([$thismonth], array_keys($nonnull));
    }

    /**
     * certificates_trend() returns a zero-filled series when none were issued.
     *
     * @return void
     */
    public function test_certificates_trend_empty(): void {
        $trend = analytics_manager::certificates_trend();
        $this->assertCount(6, $trend);
        foreach ($trend as $count) {
            $this->assertSame(0, $count);
        }
    }

    /**
     * overview() bundles the headline metrics, defaulting cleanly when empty.
     *
     * @return void
     */
    public function test_overview_bundles_metrics(): void {
        $overview = analytics_manager::overview();

        $this->assertObjectHasProperty('attendance', $overview);
        $this->assertObjectHasProperty('arrears', $overview);
        $this->assertSame(0, analytics_manager::certificates_issued());
        $this->assertSame(0, $overview->enrolments);
    }
}
