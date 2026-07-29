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
 * Unit tests for the EducheckoutSMS Platform fee structure manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

/**
 * Tests fee-structure storage, matching, and enrolment auto-assessment.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\fee\fee_structure_manager
 */
final class fee_structure_manager_test extends \advanced_testcase {
    /**
     * Resets the database and sets an admin actor before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Builds a fee-structure record from overrides on top of sane defaults.
     *
     * @param  array     $overrides Field overrides.
     * @return \stdClass            The saved fee structure record.
     */
    private function make_structure(array $overrides = []): \stdClass {
        $fields = (object) array_merge([
            'name'        => 'Enrolment fee',
            'amount'      => 100.00,
            'description' => 'Course enrolment fee',
            'applyon'     => fee_structure_manager::APPLYON_ENROLMENT,
            'pathway'     => null,
            'courseid'    => null,
            'duedays'     => null,
            'enabled'     => 1,
        ], $overrides);

        $fields->id = fee_structure_manager::save($fields);

        return $fields;
    }

    /**
     * save() inserts a new structure and stamps the authoring admin.
     *
     * @return void
     */
    public function test_save_inserts_and_stamps_author(): void {
        global $USER;

        $structure = $this->make_structure(['name' => 'Lab fee']);

        $stored = fee_structure_manager::get($structure->id);
        $this->assertNotNull($stored);
        $this->assertSame('Lab fee', $stored->name);
        $this->assertEquals(100.00, (float) $stored->amount);
        $this->assertEquals($USER->id, (int) $stored->usermodified);
        $this->assertGreaterThan(0, (int) $stored->timecreated);
    }

    /**
     * save() with an id updates in place rather than inserting.
     *
     * @return void
     */
    public function test_save_updates_in_place(): void {
        $structure = $this->make_structure();

        $structure->amount = 250.00;
        $again = fee_structure_manager::save($structure);

        $this->assertEquals($structure->id, $again);
        $this->assertEquals(250.00, (float) fee_structure_manager::get($structure->id)->amount);
        $this->assertCount(1, fee_structure_manager::get_all());
    }

    /**
     * delete() removes the structure but leaves charges it assessed untouched.
     *
     * @return void
     */
    public function test_delete_leaves_assessed_charges(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $structure = $this->make_structure(['courseid' => $course->id]);

        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);
        $this->assertCount(1, charge_manager::get_for_user($user->id));

        fee_structure_manager::delete($structure->id);

        $this->assertNull(fee_structure_manager::get($structure->id));
        // The charge survives the rule that created it.
        $this->assertCount(1, charge_manager::get_for_user($user->id));
    }

    /**
     * get_matching_enrolment() honours enabled, applyon, course, and pathway.
     *
     * @return void
     */
    public function test_get_matching_enrolment_filters(): void {
        $course = $this->getDataGenerator()->create_course();
        $other  = $this->getDataGenerator()->create_course();

        $anyany   = $this->make_structure(['name' => 'Any/any']);
        $thiscourse = $this->make_structure(['name' => 'This course', 'courseid' => $course->id]);
        $othercourse = $this->make_structure(['name' => 'Other course', 'courseid' => $other->id]);
        $pathwayfee = $this->make_structure(['name' => 'VET only', 'pathway' => 'vet']);
        $disabled = $this->make_structure(['name' => 'Disabled', 'enabled' => 0]);
        $manual   = $this->make_structure(['name' => 'Manual', 'applyon' => fee_structure_manager::APPLYON_MANUAL]);

        // An unclaimed (null pathway) enrolment matches only any-pathway rules.
        $matched = fee_structure_manager::get_matching_enrolment($course->id, null);
        $names = array_map(fn($s) => $s->name, $matched);
        $this->assertContains('Any/any', $names);
        $this->assertContains('This course', $names);
        $this->assertNotContains('Other course', $names);
        $this->assertNotContains('VET only', $names);
        $this->assertNotContains('Disabled', $names);
        $this->assertNotContains('Manual', $names);

        // A VET enrolment additionally matches the VET-scoped rule.
        $vetmatched = fee_structure_manager::get_matching_enrolment($course->id, 'vet');
        $vetnames = array_map(fn($s) => $s->name, $vetmatched);
        $this->assertContains('VET only', $vetnames);
        $this->assertContains('Any/any', $vetnames);
    }

    /**
     * assess_for_enrolment() creates a charge from a matching structure.
     *
     * @return void
     */
    public function test_assess_for_enrolment_creates_charge(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $structure = $this->make_structure(['amount' => 75.00, 'duedays' => 14]);

        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);

        $charges = charge_manager::get_for_user($user->id);
        $this->assertCount(1, $charges);
        $charge = reset($charges);
        $this->assertEquals(75.00, (float) $charge->amount);
        $this->assertEquals($structure->id, (int) $charge->feestructureid);
        $this->assertSame(charge_manager::SOURCE_FEESTRUCTURE, $charge->source);
        $this->assertSame(charge_manager::STATUS_OUTSTANDING, $charge->status);
        // A duedays of 14 sets a due date roughly two weeks out.
        $this->assertGreaterThan(time() + (13 * DAYSECS), (int) $charge->duedate);
    }

    /**
     * assess_for_enrolment() never charges the same structure twice.
     *
     * @return void
     */
    public function test_assess_for_enrolment_is_idempotent(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->make_structure();

        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);
        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);

        // A re-enrolment must not double-charge the same fee.
        $this->assertCount(1, charge_manager::get_for_user($user->id));
    }

    /**
     * assess_for_enrolment() does nothing while the fees kill-switch is off.
     *
     * @return void
     */
    public function test_assess_for_enrolment_respects_killswitch(): void {
        // Kill-switch left off (default).
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->make_structure();

        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);

        $this->assertCount(0, charge_manager::get_for_user($user->id));
    }

    /**
     * A due-date-less structure assesses a charge with no due date.
     *
     * @return void
     */
    public function test_assess_for_enrolment_without_duedays(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->make_structure(['duedays' => null]);

        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);

        $charges = charge_manager::get_for_user($user->id);
        $charge = reset($charges);
        $this->assertNull($charge->duedate);
    }

    /**
     * A zero-day structure assesses a charge due immediately, not undated.
     *
     * @return void
     */
    public function test_assess_for_enrolment_with_zero_duedays(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->make_structure(['duedays' => 0]);

        $before = time();
        fee_structure_manager::assess_for_enrolment($user->id, $course->id, null);

        $charges = charge_manager::get_for_user($user->id);
        $charge = reset($charges);
        // Zero days means due now, so a due date is set (not null) at ~assessment time.
        $this->assertNotNull($charge->duedate);
        $this->assertGreaterThanOrEqual($before, (int) $charge->duedate);
        $this->assertLessThanOrEqual(time() + 1, (int) $charge->duedate);
    }
}
