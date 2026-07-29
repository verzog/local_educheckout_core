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
 * Unit tests for the EducheckoutSMS Platform timetabling resource manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Tests bookable-resource storage, normalisation, and the kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\timetabling\resource_manager
 */
final class resource_manager_test extends \advanced_testcase {
    /**
     * Resets the database and acts as the admin before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * save() creates a resource and normalises its capacity and location.
     *
     * @return void
     */
    public function test_save_creates_and_normalises(): void {
        $id = resource_manager::save((object) [
            'type'     => resource_manager::TYPE_ROOM,
            'name'     => '  Room A101  ',
            'capacity' => '30',
            'location' => '  Building A  ',
            'active'   => 1,
        ]);

        $resource = resource_manager::get($id);
        $this->assertNotNull($resource);
        $this->assertSame(resource_manager::TYPE_ROOM, $resource->type);
        $this->assertSame('Room A101', $resource->name);
        $this->assertSame(30, (int) $resource->capacity);
        $this->assertSame('Building A', $resource->location);
        $this->assertSame(1, (int) $resource->active);
    }

    /**
     * A blank capacity or location is stored as null, not an empty value.
     *
     * @return void
     */
    public function test_save_blank_optional_fields_are_null(): void {
        $id = resource_manager::save((object) [
            'type'     => resource_manager::TYPE_EQUIPMENT,
            'name'     => 'Projector',
            'capacity' => '',
            'location' => '   ',
        ]);

        $resource = resource_manager::get($id);
        $this->assertNull($resource->capacity);
        $this->assertNull($resource->location);
    }

    /**
     * An explicitly entered zero capacity is preserved, not nulled.
     *
     * @return void
     */
    public function test_save_preserves_zero_capacity(): void {
        $id = resource_manager::save((object) [
            'type'     => resource_manager::TYPE_OTHER,
            'name'     => 'Zero',
            'capacity' => '0',
        ]);

        $this->assertSame(0, (int) resource_manager::get($id)->capacity);
    }

    /**
     * A resource saved without an active flag defaults to bookable.
     *
     * @return void
     */
    public function test_save_defaults_active_when_omitted(): void {
        $id = resource_manager::save((object) [
            'type' => resource_manager::TYPE_ROOM,
            'name' => 'Imported room',
        ]);

        $this->assertSame(1, (int) resource_manager::get($id)->active);
    }

    /**
     * An unknown type is coerced to "other" so a bad value never lands.
     *
     * @return void
     */
    public function test_save_coerces_unknown_type(): void {
        $id = resource_manager::save((object) ['type' => 'spaceship', 'name' => 'X']);

        $this->assertSame(resource_manager::TYPE_OTHER, resource_manager::get($id)->type);
    }

    /**
     * save() with an id updates the existing resource in place.
     *
     * @return void
     */
    public function test_save_updates_in_place(): void {
        $id = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'Old']);

        $again = resource_manager::save((object) [
            'id'   => $id,
            'type' => resource_manager::TYPE_ROOM,
            'name' => 'New',
        ]);

        $this->assertSame($id, $again);
        $this->assertSame('New', resource_manager::get($id)->name);
        $this->assertCount(1, resource_manager::get_all());
    }

    /**
     * get_all() orders by type then name, and can filter to bookable resources.
     *
     * @return void
     */
    public function test_get_all_orders_and_filters(): void {
        resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'Room B', 'active' => 1]);
        resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'Room A', 'active' => 1]);
        $retired = resource_manager::save((object) [
            'type'   => resource_manager::TYPE_EQUIPMENT,
            'name'   => 'Old kit',
            'active' => 0,
        ]);

        // Equipment sorts before room; within room, A before B.
        $names = array_map(static fn($r) => $r->name, resource_manager::get_all());
        $this->assertSame(['Old kit', 'Room A', 'Room B'], array_values($names));

        // Active-only excludes the retired resource.
        $active = resource_manager::get_all(true);
        $this->assertArrayNotHasKey($retired, $active);
        $this->assertCount(2, $active);
    }

    /**
     * delete() removes a resource.
     *
     * @return void
     */
    public function test_delete(): void {
        $id = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'Temp']);

        $this->assertTrue(resource_manager::delete($id));
        $this->assertNull(resource_manager::get($id));
    }

    /**
     * is_enabled() follows the timetabling kill-switch, defaulting off.
     *
     * @return void
     */
    public function test_is_enabled_kill_switch(): void {
        $this->assertFalse(resource_manager::is_enabled());

        set_config('timetabling_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(resource_manager::is_enabled());

        set_config('timetabling_enabled', 0, 'local_educheckoutsms_core');
        $this->assertFalse(resource_manager::is_enabled());
    }
}
