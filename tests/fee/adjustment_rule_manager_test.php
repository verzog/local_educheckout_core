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
 * Unit tests for the EducheckoutSMS Platform adjustment rule manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

/**
 * Tests adjustment-rule storage and scope matching.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\fee\adjustment_rule_manager
 */
final class adjustment_rule_manager_test extends \advanced_testcase {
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
     * Saves a rule from overrides on top of sane defaults.
     *
     * @param  array $overrides Field overrides.
     * @return int             The saved rule id.
     */
    private function make_rule(array $overrides = []): int {
        return adjustment_rule_manager::save((object) array_merge([
            'name'     => 'Rule',
            'type'     => adjustment_rule_manager::TYPE_DISCOUNT,
            'method'   => adjustment_rule_manager::METHOD_PERCENT,
            'value'    => 10,
            'pathway'  => null,
            'courseid' => null,
            'enabled'  => 1,
        ], $overrides));
    }

    /**
     * save() inserts, stamps the author, and get() reads it back.
     *
     * @return void
     */
    public function test_save_and_get(): void {
        global $USER;

        $id = $this->make_rule(['name' => 'Early-bird', 'value' => 15]);

        $rule = adjustment_rule_manager::get($id);
        $this->assertNotNull($rule);
        $this->assertSame('Early-bird', $rule->name);
        $this->assertEqualsWithDelta(15.0, (float) $rule->value, 0.001);
        $this->assertEquals($USER->id, (int) $rule->usermodified);
        $this->assertNull(adjustment_rule_manager::get($id + 999));
    }

    /**
     * delete() removes the rule.
     *
     * @return void
     */
    public function test_delete(): void {
        $id = $this->make_rule();

        adjustment_rule_manager::delete($id);

        $this->assertNull(adjustment_rule_manager::get($id));
        $this->assertEmpty(adjustment_rule_manager::get_all());
    }

    /**
     * get_matching honours type, enabled, course, and pathway scope.
     *
     * @return void
     */
    public function test_get_matching(): void {
        $course = $this->getDataGenerator()->create_course();
        $other  = $this->getDataGenerator()->create_course();

        $anyany   = $this->make_rule(['name' => 'Any']);
        $thiscourse = $this->make_rule(['name' => 'This course', 'courseid' => $course->id]);
        $this->make_rule(['name' => 'Other course', 'courseid' => $other->id]);
        $this->make_rule(['name' => 'VET only', 'pathway' => 'vet']);
        $this->make_rule(['name' => 'Disabled', 'enabled' => 0]);
        $this->make_rule(['name' => 'A fine', 'type' => adjustment_rule_manager::TYPE_FINE]);

        // A course charge with no pathway matches any-pathway discount rules.
        $matched = adjustment_rule_manager::get_matching(
            adjustment_rule_manager::TYPE_DISCOUNT,
            (int) $course->id,
            null
        );
        $names = array_map(fn($r) => $r->name, $matched);
        $this->assertContains('Any', $names);
        $this->assertContains('This course', $names);
        $this->assertNotContains('Other course', $names);
        $this->assertNotContains('VET only', $names);
        $this->assertNotContains('Disabled', $names);
        $this->assertNotContains('A fine', $names);

        // The fine query returns only the fine rule.
        $fines = adjustment_rule_manager::get_matching(
            adjustment_rule_manager::TYPE_FINE,
            (int) $course->id,
            null
        );
        $this->assertCount(1, $fines);
    }
}
