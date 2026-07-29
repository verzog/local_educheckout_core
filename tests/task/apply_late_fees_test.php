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
 * Unit tests for the late-fee scheduled task.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\fee\adjustment_rule_manager;
use local_educheckoutsms_core\fee\charge_manager;

/**
 * Tests that the task fines overdue charges and honours the kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\task\apply_late_fees
 */
final class apply_late_fees_test extends \advanced_testcase {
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
     * Saves a percentage fine rule that applies to any charge.
     *
     * @param  float $percent The percentage to fine.
     * @return void
     */
    private function fine_rule(float $percent): void {
        adjustment_rule_manager::save((object) [
            'name'     => 'Late fee',
            'type'     => adjustment_rule_manager::TYPE_FINE,
            'method'   => adjustment_rule_manager::METHOD_PERCENT,
            'value'    => $percent,
            'pathway'  => null,
            'courseid' => null,
            'enabled'  => 1,
        ]);
    }

    /**
     * The task fines an overdue charge when fees are enabled.
     *
     * @return void
     */
    public function test_task_fines_overdue_charge(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $user = $this->getDataGenerator()->create_user();
        $this->fine_rule(10);
        charge_manager::assess($user->id, 100.00, 'Tuition', ['duedate' => time() - DAYSECS]);

        (new apply_late_fees())->execute();

        $charges = charge_manager::get_for_user($user->id);
        $this->assertCount(2, $charges);
        $this->assertEqualsWithDelta(110.00, charge_manager::balance($user->id), 0.001);
    }

    /**
     * With fees disabled the task raises no fees.
     *
     * @return void
     */
    public function test_task_respects_killswitch(): void {
        // Kill-switch left off (default).
        $user = $this->getDataGenerator()->create_user();
        $this->fine_rule(10);
        charge_manager::assess($user->id, 100.00, 'Tuition', ['duedate' => time() - DAYSECS]);

        (new apply_late_fees())->execute();

        $this->assertCount(1, charge_manager::get_for_user($user->id));
    }
}
