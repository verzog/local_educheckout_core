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
 * Unit tests for the EducheckoutSMS Platform adjustment manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

/**
 * Tests applying discount, scholarship, and fine rules to charges.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\fee\adjustment_manager
 */
final class adjustment_manager_test extends \advanced_testcase {
    /**
     * Resets the database, sets an admin actor, and enables fees.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
    }

    /**
     * Saves an adjustment rule from overrides on top of sane defaults.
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
     * A percentage discount reduces the charge amount.
     *
     * @return void
     */
    public function test_apply_reductions_percent(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->make_rule(['method' => adjustment_rule_manager::METHOD_PERCENT, 'value' => 10]);
        $charge = charge_manager::assess($user->id, 100.00, 'Tuition');

        $reduced = adjustment_manager::apply_reductions($charge);

        $this->assertEqualsWithDelta(10.00, $reduced, 0.001);
        $this->assertEqualsWithDelta(90.00, (float) charge_manager::get((int) $charge->id)->amount, 0.001);
    }

    /**
     * A fixed discount reduces the charge by the flat amount.
     *
     * @return void
     */
    public function test_apply_reductions_fixed(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->make_rule(['method' => adjustment_rule_manager::METHOD_FIXED, 'value' => 25]);
        $charge = charge_manager::assess($user->id, 100.00, 'Tuition');

        adjustment_manager::apply_reductions($charge);

        $this->assertEqualsWithDelta(75.00, (float) charge_manager::get((int) $charge->id)->amount, 0.001);
    }

    /**
     * A reduction covering the whole charge waives it.
     *
     * @return void
     */
    public function test_apply_reductions_full_waives(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->make_rule([
            'type'   => adjustment_rule_manager::TYPE_SCHOLARSHIP,
            'method' => adjustment_rule_manager::METHOD_PERCENT,
            'value'  => 100,
        ]);
        $charge = charge_manager::assess($user->id, 100.00, 'Tuition');

        adjustment_manager::apply_reductions($charge);

        $this->assertSame(charge_manager::STATUS_WAIVED, charge_manager::get((int) $charge->id)->status);
        $this->assertEqualsWithDelta(0.0, charge_manager::balance($user->id), 0.001);
    }

    /**
     * With fees disabled nothing is reduced.
     *
     * @return void
     */
    public function test_apply_reductions_respects_killswitch(): void {
        set_config('fees_enabled', '0', 'local_educheckoutsms_core');
        $user = $this->getDataGenerator()->create_user();
        $this->make_rule(['value' => 50]);
        $charge = charge_manager::assess($user->id, 100.00, 'Tuition');

        $this->assertEqualsWithDelta(0.0, adjustment_manager::apply_reductions($charge), 0.001);
        $this->assertEqualsWithDelta(100.00, (float) charge_manager::get((int) $charge->id)->amount, 0.001);
    }

    /**
     * A fine rule raises a late-fee charge, once per rule.
     *
     * @return void
     */
    public function test_apply_late_fee_raises_charge_once(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->make_rule([
            'type'   => adjustment_rule_manager::TYPE_FINE,
            'method' => adjustment_rule_manager::METHOD_PERCENT,
            'value'  => 10,
        ]);
        $charge = charge_manager::assess($user->id, 200.00, 'Tuition', ['duedate' => time() - DAYSECS]);

        $raised = adjustment_manager::apply_late_fee($charge);

        $this->assertSame(1, $raised);
        $charges = charge_manager::get_for_user($user->id);
        $this->assertCount(2, $charges);
        // The new fine is 10% of the 200 outstanding.
        $fine = null;
        foreach ($charges as $c) {
            if ($c->source === charge_manager::SOURCE_FINE) {
                $fine = $c;
            }
        }
        $this->assertNotNull($fine);
        $this->assertEqualsWithDelta(20.00, (float) $fine->amount, 0.001);

        // Re-running does not fine the same charge again.
        $this->assertSame(0, adjustment_manager::apply_late_fee($charge));
        $this->assertCount(2, charge_manager::get_for_user($user->id));
    }

    /**
     * get_overdue_charges returns only outstanding, past-due charges.
     *
     * @return void
     */
    public function test_get_overdue_charges(): void {
        $user = $this->getDataGenerator()->create_user();
        $overdue = charge_manager::assess($user->id, 50.00, 'Overdue', ['duedate' => time() - DAYSECS]);
        charge_manager::assess($user->id, 50.00, 'Future', ['duedate' => time() + DAYSECS]);
        charge_manager::assess($user->id, 50.00, 'No due date');

        $found = adjustment_manager::get_overdue_charges(10);

        $this->assertCount(1, $found);
        $this->assertArrayHasKey((int) $overdue->id, $found);
    }

    /**
     * An already-fined charge drops out of the batch, so it cannot starve it.
     *
     * @return void
     */
    public function test_get_overdue_charges_excludes_fined(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->make_rule([
            'type'   => adjustment_rule_manager::TYPE_FINE,
            'method' => adjustment_rule_manager::METHOD_FIXED,
            'value'  => 5,
        ]);
        $charge = charge_manager::assess($user->id, 100.00, 'Tuition', ['duedate' => time() - DAYSECS]);

        // Before fining, the charge is in the batch.
        $this->assertArrayHasKey((int) $charge->id, adjustment_manager::get_overdue_charges(10));

        adjustment_manager::apply_late_fee($charge);

        // Once fined it is excluded, so newer overdue charges are reached instead.
        $this->assertArrayNotHasKey((int) $charge->id, adjustment_manager::get_overdue_charges(10));
    }
}
