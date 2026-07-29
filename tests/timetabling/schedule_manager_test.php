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
 * Unit tests for the EducheckoutSMS Platform timetabling schedule manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Tests conflict-free session booking against resources.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\timetabling\schedule_manager
 */
final class schedule_manager_test extends \advanced_testcase {
    /** A fixed base timestamp the windows are built from. */
    const BASE = 1600000000;

    /** @var int A bookable resource id. */
    private $resourceid;

    /**
     * Resets the database, acts as admin, and creates a resource.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->resourceid = resource_manager::save((object) [
            'type' => resource_manager::TYPE_ROOM,
            'name' => 'Room A',
        ]);
    }

    /**
     * Books a one-hour session on the shared resource at an hour offset.
     *
     * @param  int $starthours Hours from the base timestamp for the start.
     * @param  int $lengthhours Length of the session in hours.
     * @param  int $resourceid  The resource to book, or 0 for the shared one.
     * @return int              The booking result from schedule_manager::book().
     */
    private function book(int $starthours, int $lengthhours = 1, int $resourceid = 0): int {
        $start = self::BASE + ($starthours * HOURSECS);

        return schedule_manager::book((object) [
            'resourceid' => $resourceid ?: $this->resourceid,
            'title'      => 'Class',
            'starttime'  => $start,
            'endtime'    => $start + ($lengthhours * HOURSECS),
        ]);
    }

    /**
     * book() creates a session and returns its id.
     *
     * @return void
     */
    public function test_book_creates_session(): void {
        $id = $this->book(9);

        $this->assertGreaterThan(0, $id);
        $this->assertNotNull(schedule_manager::get($id));
    }

    /**
     * An overlapping session on the same resource is rejected.
     *
     * @return void
     */
    public function test_overlap_rejected(): void {
        $this->assertGreaterThan(0, $this->book(9, 2));

        // 10:00–11:00 overlaps the 09:00–11:00 booking.
        $this->assertSame(0, $this->book(10, 1));
        $this->assertCount(1, schedule_manager::get_all());
    }

    /**
     * Adjacent sessions that merely abut do not conflict.
     *
     * @return void
     */
    public function test_adjacent_sessions_allowed(): void {
        $this->assertGreaterThan(0, $this->book(9, 1));
        // 10:00–11:00 begins exactly as the first ends.
        $this->assertGreaterThan(0, $this->book(10, 1));
        $this->assertCount(2, schedule_manager::get_all());
    }

    /**
     * The same window on a different resource does not conflict.
     *
     * @return void
     */
    public function test_other_resource_no_conflict(): void {
        $other = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'Room B']);

        $this->assertGreaterThan(0, $this->book(9, 1));
        $this->assertGreaterThan(0, $this->book(9, 1, $other));
    }

    /**
     * A window that does not end after it starts is rejected.
     *
     * @return void
     */
    public function test_invalid_window_rejected(): void {
        $this->assertSame(0, schedule_manager::book((object) [
            'resourceid' => $this->resourceid,
            'title'      => 'Bad',
            'starttime'  => self::BASE,
            'endtime'    => self::BASE,
        ]));
    }

    /**
     * update() can move a session into a slot only its old self occupied.
     *
     * @return void
     */
    public function test_update_excludes_self(): void {
        $id = $this->book(9, 1);

        // Moving the same session within its own footprint must not self-clash.
        $moved = schedule_manager::update((object) [
            'id'         => $id,
            'resourceid' => $this->resourceid,
            'title'      => 'Class',
            'starttime'  => self::BASE + (9 * HOURSECS) + 600,
            'endtime'    => self::BASE + (10 * HOURSECS) + 600,
        ]);

        $this->assertSame($id, $moved);
    }

    /**
     * update() still refuses to move onto another session's window.
     *
     * @return void
     */
    public function test_update_onto_other_rejected(): void {
        $first  = $this->book(9, 1);
        $second = $this->book(11, 1);

        // Try to move the second session onto the first's 09:00–10:00 slot.
        $moved = schedule_manager::update((object) [
            'id'         => $second,
            'resourceid' => $this->resourceid,
            'title'      => 'Class',
            'starttime'  => self::BASE + (9 * HOURSECS),
            'endtime'    => self::BASE + (10 * HOURSECS),
        ]);

        $this->assertSame(0, $moved);
        // The second session is unchanged at 11:00.
        $this->assertSame(self::BASE + (11 * HOURSECS), (int) schedule_manager::get($second)->starttime);
        unset($first);
    }

    /**
     * A new booking against a retired resource is rejected server-side.
     *
     * @return void
     */
    public function test_inactive_resource_rejected(): void {
        $retired = resource_manager::save((object) [
            'type'   => resource_manager::TYPE_ROOM,
            'name'   => 'Closed',
            'active' => 0,
        ]);
        $start = self::BASE + (9 * HOURSECS);

        $this->assertSame(0, schedule_manager::book((object) [
            'resourceid' => $retired,
            'title'      => 'Class',
            'starttime'  => $start,
            'endtime'    => $start + HOURSECS,
        ]));
    }

    /**
     * An existing session can be edited while it stays on its now-retired resource.
     *
     * @return void
     */
    public function test_update_keeps_retired_resource(): void {
        $id = $this->book(9, 1);

        // Retire the resource after the booking was made.
        resource_manager::save((object) [
            'id'     => $this->resourceid,
            'type'   => resource_manager::TYPE_ROOM,
            'name'   => 'Room A',
            'active' => 0,
        ]);

        // A title change keeping the same (now retired) resource still saves.
        $saved = schedule_manager::update((object) [
            'id'         => $id,
            'resourceid' => $this->resourceid,
            'title'      => 'Renamed class',
            'starttime'  => self::BASE + (9 * HOURSECS),
            'endtime'    => self::BASE + (10 * HOURSECS),
        ]);

        $this->assertSame($id, $saved);
        $this->assertSame('Renamed class', schedule_manager::get($id)->title);
    }

    /**
     * get_for_user() returns only sessions for the user's enrolled courses.
     *
     * @return void
     */
    public function test_get_for_user_scoped_to_enrolment(): void {
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $othercourse = $this->getDataGenerator()->create_course();

        $start = self::BASE + (9 * HOURSECS);
        $mine = schedule_manager::book((object) [
            'resourceid' => $this->resourceid,
            'courseid'   => $course->id,
            'title'      => 'My class',
            'starttime'  => $start,
            'endtime'    => $start + HOURSECS,
        ]);
        // A course the user is not enrolled in, and a session with no course.
        schedule_manager::book((object) [
            'resourceid' => $this->resourceid,
            'courseid'   => $othercourse->id,
            'title'      => 'Other class',
            'starttime'  => $start + (2 * HOURSECS),
            'endtime'    => $start + (3 * HOURSECS),
        ]);
        schedule_manager::book((object) [
            'resourceid' => $this->resourceid,
            'title'      => 'No course',
            'starttime'  => $start + (4 * HOURSECS),
            'endtime'    => $start + (5 * HOURSECS),
        ]);

        $this->assertSame([$mine], array_keys(schedule_manager::get_for_user((int) $user->id)));
    }

    /**
     * Sessions of a hidden course are withheld from a user who cannot see it.
     *
     * @return void
     */
    public function test_get_for_user_excludes_hidden_courses(): void {
        $user = $this->getDataGenerator()->create_user();
        $hidden = $this->getDataGenerator()->create_course(['visible' => 0]);
        $this->getDataGenerator()->enrol_user($user->id, $hidden->id);

        $start = self::BASE + (9 * HOURSECS);
        schedule_manager::book((object) [
            'resourceid' => $this->resourceid,
            'courseid'   => $hidden->id,
            'title'      => 'Hidden class',
            'starttime'  => $start,
            'endtime'    => $start + HOURSECS,
        ]);

        // A student without viewhiddencourses sees no sessions from it.
        $this->assertEmpty(schedule_manager::get_for_user((int) $user->id));
    }

    /**
     * book() stores a known session type and coerces an unknown one to class.
     *
     * @return void
     */
    public function test_book_stores_session_type(): void {
        $start = self::BASE + (9 * HOURSECS);

        $exam = schedule_manager::book((object) [
            'resourceid'  => $this->resourceid,
            'title'       => 'Final',
            'sessiontype' => schedule_manager::TYPE_EXAM,
            'starttime'   => $start,
            'endtime'     => $start + HOURSECS,
        ]);
        $this->assertSame(schedule_manager::TYPE_EXAM, schedule_manager::get($exam)->sessiontype);

        $bad = schedule_manager::book((object) [
            'resourceid'  => $this->resourceid,
            'title'       => 'X',
            'sessiontype' => 'party',
            'starttime'   => $start + (2 * HOURSECS),
            'endtime'     => $start + (3 * HOURSECS),
        ]);
        $this->assertSame(schedule_manager::TYPE_CLASS, schedule_manager::get($bad)->sessiontype);
    }

    /**
     * delete() removes a session and frees its slot.
     *
     * @return void
     */
    public function test_delete_frees_slot(): void {
        $id = $this->book(9, 1);
        $this->assertTrue(schedule_manager::delete($id));
        $this->assertNull(schedule_manager::get($id));

        // The slot is bookable again once the session is gone.
        $this->assertGreaterThan(0, $this->book(9, 1));
    }
}
