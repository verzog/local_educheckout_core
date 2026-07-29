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
 * Unit tests for academic transcript generation.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests transcript row aggregation and PDF rendering.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\transcript
 */
final class transcript_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Rows aggregate a learner's certificates with their snapshot course names.
     *
     * @return void
     */
    public function test_rows_for_user_gathers_certificates(): void {
        $user  = $this->getDataGenerator()->create_user();
        $alpha = $this->getDataGenerator()->create_course(['fullname' => 'Alpha']);
        $beta  = $this->getDataGenerator()->create_course(['fullname' => 'Beta']);

        manager::issue($user->id, $alpha->id);
        manager::issue($user->id, $beta->id);

        $rows = transcript::rows_for_user($user->id);

        $this->assertCount(2, $rows);
        $names = array_map(static fn($row) => $row->coursename, $rows);
        $this->assertContains('Alpha', $names);
        $this->assertContains('Beta', $names);
    }

    /**
     * A certificate past its expiry is flagged expired in the transcript row.
     *
     * @return void
     */
    public function test_rows_flag_expired(): void {
        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        manager::issue($user->id, $course->id, null, time() - 100);

        $rows = transcript::rows_for_user($user->id);
        $this->assertCount(1, $rows);
        $this->assertTrue($rows[0]->expired);
    }

    /**
     * Rows come back oldest first.
     *
     * @return void
     */
    public function test_rows_ordered_oldest_first(): void {
        global $DB;

        $user   = $this->getDataGenerator()->create_user();
        $first  = $this->getDataGenerator()->create_course(['fullname' => 'First']);
        $second = $this->getDataGenerator()->create_course(['fullname' => 'Second']);

        $c1 = manager::issue($user->id, $first->id);
        $c2 = manager::issue($user->id, $second->id);

        // Make the ordering deterministic regardless of same-second inserts.
        $DB->set_field('local_educheckoutsms_core_certificates', 'timecreated', 1000, ['id' => $c1->id]);
        $DB->set_field('local_educheckoutsms_core_certificates', 'timecreated', 2000, ['id' => $c2->id]);

        $rows = transcript::rows_for_user($user->id);
        $this->assertSame('First', $rows[0]->coursename);
        $this->assertSame('Second', $rows[1]->coursename);
    }

    /**
     * A learner's transcript renders to a real PDF.
     *
     * @return void
     */
    public function test_render_for_user_produces_pdf(): void {
        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        manager::issue($user->id, $course->id);

        $pdf = transcript::render_for_user($user->id);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * A learner with no certificates still gets a valid (empty) transcript PDF.
     *
     * @return void
     */
    public function test_render_for_user_without_certificates(): void {
        $user = $this->getDataGenerator()->create_user();

        $pdf = transcript::render_for_user($user->id);
        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
