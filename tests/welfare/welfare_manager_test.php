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
 * Unit tests for the EducheckoutSMS Platform welfare-profile manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\welfare;

/**
 * Tests the per-learner welfare profile store.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\welfare\welfare_manager
 */
final class welfare_manager_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * The kill-switch is off by default and on only when set.
     *
     * @return void
     */
    public function test_is_enabled(): void {
        $this->assertFalse(welfare_manager::is_enabled());

        set_config('welfare_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(welfare_manager::is_enabled());
    }

    /**
     * The self-service opt-in is off by default and independent of the
     * welfare kill-switch.
     *
     * @return void
     */
    public function test_self_service_enabled(): void {
        $this->assertFalse(welfare_manager::self_service_enabled());

        // The opt-in is its own flag; enabling the welfare surface alone does
        // not enable self-service.
        set_config('welfare_enabled', 1, 'local_educheckoutsms_core');
        $this->assertFalse(welfare_manager::self_service_enabled());

        set_config('welfare_selfservice_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(welfare_manager::self_service_enabled());
    }

    /**
     * A save creates a profile that get() reads back with its fields.
     *
     * @return void
     */
    public function test_save_creates_profile(): void {
        $user = $this->getDataGenerator()->create_user();

        $id = welfare_manager::save((int) $user->id, (object) [
            'emergencyname'  => 'Pat Carer',
            'emergencyphone' => '0400 000 000',
            'medical'        => 'Asthma',
            'allergies'      => 'Peanuts',
            'dietary'        => 'Vegetarian',
        ]);

        $this->assertGreaterThan(0, $id);

        $record = welfare_manager::get((int) $user->id);
        $this->assertNotNull($record);
        $this->assertSame('Pat Carer', $record->emergencyname);
        $this->assertSame('0400 000 000', $record->emergencyphone);
        $this->assertSame('Asthma', $record->medical);
        $this->assertSame('Peanuts', $record->allergies);
        $this->assertSame('Vegetarian', $record->dietary);
    }

    /**
     * A second save for the same learner updates the row rather than adding one.
     *
     * @return void
     */
    public function test_save_upserts(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();

        $first = welfare_manager::save((int) $user->id, (object) ['medical' => 'Asthma']);
        $second = welfare_manager::save((int) $user->id, (object) ['medical' => 'Asthma, hay fever']);

        $this->assertSame($first, $second);
        $this->assertSame(1, $DB->count_records(welfare_manager::TABLE, ['userid' => $user->id]));
        $this->assertSame('Asthma, hay fever', welfare_manager::get((int) $user->id)->medical);
    }

    /**
     * Empty or whitespace-only fields are stored as null, not an empty string.
     *
     * @return void
     */
    public function test_save_nulls_empty_fields(): void {
        $user = $this->getDataGenerator()->create_user();

        welfare_manager::save((int) $user->id, (object) [
            'emergencyname' => 'Only Contact',
            'medical'       => '   ',
            'allergies'     => '',
        ]);

        $record = welfare_manager::get((int) $user->id);
        $this->assertSame('Only Contact', $record->emergencyname);
        $this->assertNull($record->medical);
        $this->assertNull($record->allergies);
        // A field never supplied is also null.
        $this->assertNull($record->dietary);
    }

    /**
     * get() returns null when the learner has no profile.
     *
     * @return void
     */
    public function test_get_null_when_none(): void {
        $user = $this->getDataGenerator()->create_user();

        $this->assertNull(welfare_manager::get((int) $user->id));
    }

    /**
     * delete() removes a learner's profile.
     *
     * @return void
     */
    public function test_delete(): void {
        $user = $this->getDataGenerator()->create_user();
        welfare_manager::save((int) $user->id, (object) ['medical' => 'Asthma']);

        welfare_manager::delete((int) $user->id);

        $this->assertNull(welfare_manager::get((int) $user->id));
    }
}
