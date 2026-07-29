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
 * Unit tests for the EducheckoutSMS Platform attendance manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\attendance;

use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;

/**
 * Tests recording and reading per-learner session attendance.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\attendance\attendance_manager
 */
final class attendance_manager_test extends \advanced_testcase {
    /** A fixed base timestamp the session window is built from. */
    const BASE = 1600000000;

    /** @var int A session id to mark against. */
    private $sessionid;

    /** @var int A bookable room resource id. */
    private $roomid;

    /**
     * Resets the database, acts as admin, and books a session to mark.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('attendance_enabled', 1, 'local_educheckoutsms_core');

        $this->roomid = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $this->sessionid = schedule_manager::book((object) [
            'resourceid' => $this->roomid,
            'title'      => 'Lesson',
            'starttime'  => self::BASE,
            'endtime'    => self::BASE + HOURSECS,
        ]);
    }

    /**
     * Books a one-hour session for a course at an hour offset on the shared room.
     *
     * @param  int $courseid   The course the session is for.
     * @param  int $starthours Hours from the base timestamp for the start.
     * @return int             The booked session id.
     */
    private function course_session(int $courseid, int $starthours): int {
        $start = self::BASE + ($starthours * HOURSECS);

        return schedule_manager::book((object) [
            'resourceid' => $this->roomid,
            'courseid'   => $courseid,
            'title'      => 'Lesson',
            'starttime'  => $start,
            'endtime'    => $start + HOURSECS,
        ]);
    }

    /**
     * A mark is created and can be read back for the learner.
     *
     * @return void
     */
    public function test_mark_creates_and_reads(): void {
        $user = $this->getDataGenerator()->create_user();

        $id = attendance_manager::mark($this->sessionid, (int) $user->id, attendance_manager::STATUS_PRESENT);

        $this->assertGreaterThan(0, $id);
        $mark = attendance_manager::get_mark($this->sessionid, (int) $user->id);
        $this->assertNotNull($mark);
        $this->assertSame(attendance_manager::STATUS_PRESENT, $mark->status);
    }

    /**
     * Re-marking a learner updates the existing row instead of duplicating it.
     *
     * @return void
     */
    public function test_mark_updates_existing(): void {
        $user = $this->getDataGenerator()->create_user();

        $first = attendance_manager::mark($this->sessionid, (int) $user->id, attendance_manager::STATUS_PRESENT);
        $second = attendance_manager::mark(
            $this->sessionid,
            (int) $user->id,
            attendance_manager::STATUS_ABSENT,
            'Called in sick'
        );

        $this->assertSame($first, $second);
        $this->assertCount(1, attendance_manager::get_for_session($this->sessionid));
        $mark = attendance_manager::get_mark($this->sessionid, (int) $user->id);
        $this->assertSame(attendance_manager::STATUS_ABSENT, $mark->status);
        $this->assertSame('Called in sick', $mark->remarks);
    }

    /**
     * An unknown status value is rejected.
     *
     * @return void
     */
    public function test_mark_rejects_unknown_status(): void {
        $user = $this->getDataGenerator()->create_user();

        $this->assertSame(0, attendance_manager::mark($this->sessionid, (int) $user->id, 'truant'));
        $this->assertEmpty(attendance_manager::get_for_session($this->sessionid));
    }

    /**
     * A mark against a session that does not exist is rejected.
     *
     * @return void
     */
    public function test_mark_rejects_missing_session(): void {
        $user = $this->getDataGenerator()->create_user();

        $this->assertSame(0, attendance_manager::mark(0, (int) $user->id, attendance_manager::STATUS_PRESENT));
        $this->assertSame(
            0,
            attendance_manager::mark($this->sessionid + 999, (int) $user->id, attendance_manager::STATUS_PRESENT)
        );
    }

    /**
     * get_for_session() returns one row per learner, keyed by user id.
     *
     * @return void
     */
    public function test_get_for_session_keyed_by_user(): void {
        $alice = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();

        attendance_manager::mark($this->sessionid, (int) $alice->id, attendance_manager::STATUS_PRESENT);
        attendance_manager::mark($this->sessionid, (int) $bob->id, attendance_manager::STATUS_LATE);

        $marks = attendance_manager::get_for_session($this->sessionid);
        $this->assertCount(2, $marks);
        $this->assertArrayHasKey((int) $alice->id, $marks);
        $this->assertArrayHasKey((int) $bob->id, $marks);
        $this->assertSame(attendance_manager::STATUS_PRESENT, $marks[(int) $alice->id]->status);
        $this->assertSame(attendance_manager::STATUS_LATE, $marks[(int) $bob->id]->status);
    }

    /**
     * delete() removes a mark.
     *
     * @return void
     */
    public function test_delete_removes_mark(): void {
        $user = $this->getDataGenerator()->create_user();
        $id = attendance_manager::mark($this->sessionid, (int) $user->id, attendance_manager::STATUS_EXCUSED);

        $this->assertTrue(attendance_manager::delete($id));
        $this->assertNull(attendance_manager::get($id));
        $this->assertEmpty(attendance_manager::get_for_session($this->sessionid));
    }

    /**
     * With the kill-switch off, a mark is refused and nothing is written.
     *
     * @return void
     */
    public function test_mark_blocked_when_disabled(): void {
        set_config('attendance_enabled', 0, 'local_educheckoutsms_core');
        $user = $this->getDataGenerator()->create_user();

        $this->assertSame(
            0,
            attendance_manager::mark($this->sessionid, (int) $user->id, attendance_manager::STATUS_PRESENT)
        );
        $this->assertEmpty(attendance_manager::get_for_session($this->sessionid));
    }

    /**
     * Deleting a session removes the attendance marks recorded against it.
     *
     * @return void
     */
    public function test_deleting_session_removes_marks(): void {
        $user = $this->getDataGenerator()->create_user();
        attendance_manager::mark($this->sessionid, (int) $user->id, attendance_manager::STATUS_PRESENT);
        $this->assertCount(1, attendance_manager::get_for_session($this->sessionid));

        schedule_manager::delete($this->sessionid);

        $this->assertEmpty(attendance_manager::get_for_session($this->sessionid));
    }

    /**
     * get_course_learners() returns active gradebook-role learners, keyed by id.
     *
     * @return void
     */
    public function test_get_course_learners_returns_students(): void {
        $course = $this->getDataGenerator()->create_course();
        $alice = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($alice->id, $course->id);
        $this->getDataGenerator()->enrol_user($bob->id, $course->id);

        $learners = attendance_manager::get_course_learners((int) $course->id);

        $this->assertEqualsCanonicalizing(
            [(int) $alice->id, (int) $bob->id],
            array_keys($learners)
        );
        // The name fields fullname() needs are present on each record.
        $this->assertObjectHasProperty('firstname', $learners[(int) $alice->id]);
    }

    /**
     * get_course_learners() excludes teachers and other non-learner roles.
     *
     * @return void
     */
    public function test_get_course_learners_excludes_teachers(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->assertSame(
            [(int) $student->id],
            array_keys(attendance_manager::get_course_learners((int) $course->id))
        );
    }

    /**
     * get_course_learners() yields none for a missing course.
     *
     * @return void
     */
    public function test_get_course_learners_missing_course(): void {
        $this->assertSame([], attendance_manager::get_course_learners(0));
        $this->assertSame([], attendance_manager::get_course_learners(999999));
    }

    /**
     * get_for_learner() returns the learner's marks joined to session details.
     *
     * @return void
     */
    public function test_get_for_learner(): void {
        $user = $this->getDataGenerator()->create_user();
        attendance_manager::mark($this->sessionid, (int) $user->id, attendance_manager::STATUS_ABSENT, 'Sick');

        $rows = attendance_manager::get_for_learner((int) $user->id);
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertSame(attendance_manager::STATUS_ABSENT, $row->status);
        $this->assertSame('Sick', $row->remarks);
        $this->assertSame('Lesson', $row->title);
        $this->assertSame(self::BASE, (int) $row->starttime);
    }

    /**
     * course_summary() tallies each roster learner's marks and rate.
     *
     * @return void
     */
    public function test_course_summary(): void {
        $course = $this->getDataGenerator()->create_course();
        $alice = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($alice->id, $course->id);
        $this->getDataGenerator()->enrol_user($bob->id, $course->id);

        // Two sessions for the course.
        $one = $this->course_session($course->id, 9);
        $two = $this->course_session($course->id, 11);

        // Alice: present then late (both attended → 100%). Bob: absent then
        // excused (attended none of the marked → 0%).
        attendance_manager::mark($one, (int) $alice->id, attendance_manager::STATUS_PRESENT);
        attendance_manager::mark($two, (int) $alice->id, attendance_manager::STATUS_LATE);
        attendance_manager::mark($one, (int) $bob->id, attendance_manager::STATUS_ABSENT);
        attendance_manager::mark($two, (int) $bob->id, attendance_manager::STATUS_EXCUSED);

        $summary = attendance_manager::course_summary((int) $course->id);

        $this->assertEqualsCanonicalizing([(int) $alice->id, (int) $bob->id], array_keys($summary));
        $this->assertSame(1, $summary[(int) $alice->id]->present);
        $this->assertSame(1, $summary[(int) $alice->id]->late);
        $this->assertSame(100, $summary[(int) $alice->id]->rate);
        $this->assertSame(1, $summary[(int) $bob->id]->absent);
        $this->assertSame(1, $summary[(int) $bob->id]->excused);
        $this->assertSame(0, $summary[(int) $bob->id]->rate);
    }

    /**
     * A learner with no marks yet has a null rate, not a divide-by-zero.
     *
     * @return void
     */
    public function test_course_summary_unmarked_learner(): void {
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->course_session($course->id, 9);

        $summary = attendance_manager::course_summary((int) $course->id);
        $this->assertNull($summary[(int) $user->id]->rate);
        $this->assertSame(0, $summary[(int) $user->id]->marked);
    }

    /**
     * statuses() lists exactly the four supported values.
     *
     * @return void
     */
    public function test_statuses(): void {
        $this->assertSame(
            [
                attendance_manager::STATUS_PRESENT,
                attendance_manager::STATUS_ABSENT,
                attendance_manager::STATUS_LATE,
                attendance_manager::STATUS_EXCUSED,
            ],
            attendance_manager::statuses()
        );
    }
}
