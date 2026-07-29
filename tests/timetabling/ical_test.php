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
 * Unit tests for the EducheckoutSMS Platform timetable iCalendar renderer.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Tests iCalendar rendering of scheduled sessions.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\timetabling\ical
 */
final class ical_test extends \advanced_testcase {
    /**
     * Resets the database and acts as admin before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * generate() renders a valid event with escaped text and a UTC window.
     *
     * @return void
     */
    public function test_generate_renders_event(): void {
        $resourceid = resource_manager::save((object) [
            'type' => resource_manager::TYPE_ROOM,
            'name' => 'Room A',
        ]);
        $start = 1600000000;
        schedule_manager::book((object) [
            'resourceid' => $resourceid,
            'title'      => 'Maths; Yr 1, group A',
            'starttime'  => $start,
            'endtime'    => $start + HOURSECS,
        ]);

        $ics = ical::generate(schedule_manager::get_all());

        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('DTSTART:' . gmdate('Ymd\THis\Z', $start), $ics);
        $this->assertStringContainsString('DTEND:' . gmdate('Ymd\THis\Z', $start + HOURSECS), $ics);
        $this->assertStringContainsString('LOCATION:Room A', $ics);
        // The comma and semicolon in the title are escaped per RFC 5545.
        $this->assertStringContainsString('SUMMARY:Maths\; Yr 1\, group A', $ics);
        $this->assertStringContainsString('END:VCALENDAR', $ics);
        // Content lines are CRLF-terminated.
        $this->assertStringContainsString("\r\n", $ics);
    }

    /**
     * generate() returns a valid, event-free calendar for no sessions.
     *
     * @return void
     */
    public function test_generate_empty(): void {
        $ics = ical::generate([]);

        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('END:VCALENDAR', $ics);
        $this->assertStringNotContainsString('BEGIN:VEVENT', $ics);
    }
}
