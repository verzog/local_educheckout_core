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
 * Unit tests for the EducheckoutSMS Platform user identity manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for the user identity manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\user_manager
 */
final class user_manager_test extends \advanced_testcase {
    /**
     * ensure_record() creates a row on first call and returns its id.
     *
     * @return void
     */
    public function test_ensure_record_creates_row(): void {
        global $DB;
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        $id = user_manager::ensure_record($user->id, 'vet');

        $this->assertGreaterThan(0, $id);

        $record = $DB->get_record('local_educheckoutsms_core_users', ['userid' => $user->id]);
        $this->assertNotFalse($record);
        $this->assertEquals('vet', $record->pathway);
        $this->assertGreaterThan(0, $record->timecreated);
        $this->assertGreaterThan(0, $record->timemodified);
    }

    /**
     * Calling ensure_record() twice keeps a single row and returns the same id.
     *
     * @return void
     */
    public function test_ensure_record_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        $first  = user_manager::ensure_record($user->id, 'vet');
        $second = user_manager::ensure_record($user->id, 'vet');

        $this->assertEquals($first, $second);
        $this->assertEquals(
            1,
            $DB->count_records('local_educheckoutsms_core_users', ['userid' => $user->id])
        );
    }

    /**
     * The originating pathway is filled on first touch and never overwritten.
     *
     * @return void
     */
    public function test_ensure_record_first_touch_pathway_wins(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        // First touch with no pathway: the record exists but stays unclaimed.
        user_manager::ensure_record($user->id, null);
        $this->assertNull(user_manager::get_pathway($user->id));

        // The first non-null pathway is recorded.
        user_manager::ensure_record($user->id, 'vet');
        $this->assertEquals('vet', user_manager::get_pathway($user->id));

        // A later, different pathway does not overwrite the original.
        user_manager::ensure_record($user->id, 'he');
        $this->assertEquals('vet', user_manager::get_pathway($user->id));
    }

    /**
     * get_record() returns null when absent and the row object when present.
     *
     * @return void
     */
    public function test_get_record(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        $this->assertNull(user_manager::get_record($user->id));

        user_manager::ensure_record($user->id, 'vet');

        $record = user_manager::get_record($user->id);
        $this->assertNotNull($record);
        $this->assertEquals($user->id, $record->userid);
    }

    /**
     * get_pathway() returns null without a pathway and the value with one.
     *
     * @return void
     */
    public function test_get_pathway(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        $this->assertNull(user_manager::get_pathway($user->id));

        user_manager::ensure_record($user->id, 'membership');
        $this->assertEquals('membership', user_manager::get_pathway($user->id));
    }

    /**
     * set_pathway() creates the record if needed and overwrites any existing value.
     *
     * @return void
     */
    public function test_set_pathway_overwrites_and_creates(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        // Creates the record when none exists yet.
        $this->assertTrue(user_manager::set_pathway($user->id, 'vet'));
        $this->assertEquals('vet', user_manager::get_pathway($user->id));

        // Deliberately overwrites, unlike ensure_record().
        $this->assertTrue(user_manager::set_pathway($user->id, 'he'));
        $this->assertEquals('he', user_manager::get_pathway($user->id));

        // Can clear the pathway back to null.
        $this->assertTrue(user_manager::set_pathway($user->id, null));
        $this->assertNull(user_manager::get_pathway($user->id));
    }
}
