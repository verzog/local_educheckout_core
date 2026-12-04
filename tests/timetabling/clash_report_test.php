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
 * Unit tests for the EducheckoutSMS Platform learner clash report.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Tests detection of learners double-booked across overlapping sessions.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\timetabling\clash_report
 */
final class clash_report_test extends \advanced_testcase {
    /** A fixed base timestamp the windows are built from. */
    const BASE = 1600000000;

    /** @var int First room resource id. */
    private $rooma;

    /** @var int Second room resource id. */
    private $roomb;

    /**
     * Resets the database, acts as admin, and creates two rooms.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->rooma = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $this->roomb = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'B']);
    }

    /**
     * Books a session on a room for a course at an hour offset.
     *
     * @param  int    $resourceid  The room to book.
     * @param  int    $courseid    The course the session is for.
     * @param  int    $starthours  Hours from the base for the start.
     * @param  int    $lengthhours Length in hours.
     * @param  string $type        The session type.
     * @return int                 The booking result.
     */
    private function book(int $resourceid, int $courseid, int $starthours, int $lengthhours = 1, string $type = 'class'): int {
        $start = self::BASE + ($starthours * HOURSECS);

        return schedule_manager::book((object) [
            'resourceid'  => $resourceid,
            'courseid'    => $courseid,
            'sessiontype' => $type,
            'title'       => 'S',
            'starttime'   => $start,
            'endtime'     => $start + ($lengthhours * HOURSECS),
        ]);
    }

    /**
     * Enrols a fresh user in the given courses and returns them.
     *
     * @param  int[] $courseids The courses to enrol into.
     * @return \stdClass          The user.
     */
    private function learner_in(array $courseids): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        foreach ($courseids as $courseid) {
            $this->getDataGenerator()->enrol_user($user->id, $courseid);
        }

        return $user;
    }

    /**
     * A learner in two courses with overlapping sessions is a clash.
     *
     * @return void
     */
    public function test_detects_learner_clash(): void {
        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();
        $this->learner_in([$ca->id, $cb->id]);

        $this->book($this->rooma, $ca->id, 9, 2);   // Runs 09:00 to 11:00.
        $this->book($this->roomb, $cb->id, 10, 1);  // Overlaps, 10:00 to 11:00.

        $clashes = clash_report::find();
        $this->assertCount(1, $clashes);
        $this->assertSame(1, (int) $clashes[0]->learners);
    }

    /**
     * A learner enrolled in only one of the two courses is not a clash.
     *
     * @return void
     */
    public function test_no_clash_when_not_in_both(): void {
        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();
        $this->learner_in([$ca->id]);

        $this->book($this->rooma, $ca->id, 9, 2);
        $this->book($this->roomb, $cb->id, 10, 1);

        $this->assertEmpty(clash_report::find());
    }

    /**
     * Abutting sessions (no time overlap) are not a clash.
     *
     * @return void
     */
    public function test_no_clash_when_not_overlapping(): void {
        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();
        $this->learner_in([$ca->id, $cb->id]);

        $this->book($this->rooma, $ca->id, 9, 1);   // Runs 09:00 to 10:00.
        $this->book($this->roomb, $cb->id, 10, 1);  // Abuts, 10:00 to 11:00.

        $this->assertEmpty(clash_report::find());
    }

    /**
     * The type filter restricts the report to one session kind.
     *
     * @return void
     */
    public function test_type_filter(): void {
        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();
        $this->learner_in([$ca->id, $cb->id]);

        // An exam clash in the morning and a class clash in the afternoon.
        $this->book($this->rooma, $ca->id, 9, 2, schedule_manager::TYPE_EXAM);
        $this->book($this->roomb, $cb->id, 10, 1, schedule_manager::TYPE_EXAM);
        $this->book($this->rooma, $ca->id, 14, 2, schedule_manager::TYPE_CLASS);
        $this->book($this->roomb, $cb->id, 15, 1, schedule_manager::TYPE_CLASS);

        $this->assertCount(1, clash_report::find(0, schedule_manager::TYPE_EXAM));
        $this->assertCount(2, clash_report::find());
    }

    /**
     * A mixed exam/class overlap still surfaces under the exam filter.
     *
     * @return void
     */
    public function test_type_filter_includes_mixed(): void {
        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();
        $this->learner_in([$ca->id, $cb->id]);

        // An exam on one course overlapping a class on the other.
        $this->book($this->rooma, $ca->id, 9, 2, schedule_manager::TYPE_EXAM);
        $this->book($this->roomb, $cb->id, 10, 1, schedule_manager::TYPE_CLASS);

        $this->assertCount(1, clash_report::find(0, schedule_manager::TYPE_EXAM));
    }

    /**
     * A session whose course was later deleted is skipped, not fatal.
     *
     * @return void
     */
    public function test_deleted_course_ignored(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();
        $this->learner_in([$ca->id, $cb->id]);

        $this->book($this->rooma, $ca->id, 9, 2);
        $this->book($this->roomb, $cb->id, 10, 1);

        // Deleting one course leaves its stale session pointing at nothing; the
        // report must ignore it rather than throw on the missing context.
        delete_course($ca->id, false);

        $this->assertEmpty(clash_report::find());
    }

    /**
     * Only gradable (learner-role) enrolments count; a teacher does not clash.
     *
     * @return void
     */
    public function test_only_learner_roles_counted(): void {
        $ca = $this->getDataGenerator()->create_course();
        $cb = $this->getDataGenerator()->create_course();

        // A teacher in both courses is not a learner, so no clash is reported.
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $ca->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $cb->id, 'editingteacher');

        $this->book($this->rooma, $ca->id, 9, 2);
        $this->book($this->roomb, $cb->id, 10, 1);

        $this->assertEmpty(clash_report::find());
    }
}
