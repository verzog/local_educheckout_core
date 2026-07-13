<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Unit tests for the EduCheckout Platform charge manager.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\fee;

/**
 * Tests for fee-charge assessment, status transitions, and balances.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckout_core\fee\charge_manager
 */
final class charge_manager_test extends \advanced_testcase {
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
     * Records a raw allocation against a charge (bypasses the allocator).
     *
     * @param  int   $chargeid The charge id.
     * @param  float $amount   The amount to allocate.
     * @return void
     */
    private function allocate(int $chargeid, float $amount): void {
        global $DB;

        $DB->insert_record(charge_manager::ALLOCATION_TABLE, (object) [
            'paymentid'   => 0,
            'chargeid'    => $chargeid,
            'amount'      => $amount,
            'timecreated' => 1,
        ]);
    }

    /**
     * get_overdue() returns only outstanding charges past their due date.
     *
     * @return void
     */
    public function test_get_overdue(): void {
        $user = $this->getDataGenerator()->create_user();

        $overdue = charge_manager::assess($user->id, 50.00, 'Late', ['duedate' => time() - DAYSECS]);
        // Not due yet, no due date, and paid/waived charges must be excluded.
        charge_manager::assess($user->id, 10.00, 'Future', ['duedate' => time() + DAYSECS]);
        charge_manager::assess($user->id, 10.00, 'Undated');
        $paid = charge_manager::assess($user->id, 20.00, 'Paid', ['duedate' => time() - DAYSECS]);
        charge_manager::waive($paid->id);

        $result = charge_manager::get_overdue();

        $this->assertSame([$overdue->id], array_keys($result));
    }

    /**
     * assess() creates an outstanding charge for the student.
     *
     * @return void
     */
    public function test_assess_creates_outstanding_charge(): void {
        $user = $this->getDataGenerator()->create_user();

        $charge = charge_manager::assess($user->id, 120.00, 'Tuition');

        $this->assertGreaterThan(0, $charge->id);
        $this->assertSame(charge_manager::STATUS_OUTSTANDING, $charge->status);
        $this->assertEquals(120.00, (float) $charge->amount);
        $this->assertSame('Tuition', charge_manager::get($charge->id)->description);
    }

    /**
     * A student's balance is the sum of their outstanding charges.
     *
     * @return void
     */
    public function test_balance_sums_outstanding(): void {
        $user = $this->getDataGenerator()->create_user();
        charge_manager::assess($user->id, 100.00);
        charge_manager::assess($user->id, 50.00);

        $this->assertEquals(150.00, charge_manager::balance($user->id));
    }

    /**
     * Waiving an outstanding charge removes it from the balance.
     *
     * @return void
     */
    public function test_waive_removes_from_balance(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);

        $this->assertTrue(charge_manager::waive($charge->id));
        $this->assertSame(charge_manager::STATUS_WAIVED, charge_manager::get($charge->id)->status);
        $this->assertEquals(0.0, charge_manager::balance($user->id));
    }

    /**
     * Cancelling an outstanding charge removes it from the balance.
     *
     * @return void
     */
    public function test_cancel_removes_from_balance(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);

        $this->assertTrue(charge_manager::cancel($charge->id));
        $this->assertSame(charge_manager::STATUS_CANCELLED, charge_manager::get($charge->id)->status);
        $this->assertEquals(0.0, charge_manager::balance($user->id));
    }

    /**
     * Only an outstanding charge can change status.
     *
     * @return void
     */
    public function test_status_change_only_from_outstanding(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);

        $this->assertTrue(charge_manager::waive($charge->id));
        // A second transition on the now-waived charge is refused.
        $this->assertFalse(charge_manager::cancel($charge->id));
        $this->assertFalse(charge_manager::waive($charge->id));
    }

    /**
     * A partial allocation reduces the outstanding amount but not the status.
     *
     * @return void
     */
    public function test_partial_allocation_reduces_outstanding(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);

        $this->allocate($charge->id, 40.00);

        $this->assertEquals(40.00, charge_manager::allocated($charge->id));
        $this->assertEquals(60.00, charge_manager::outstanding_amount(charge_manager::get($charge->id)));
        $this->assertEquals(60.00, charge_manager::balance($user->id));
        // Not yet fully covered, so it stays outstanding.
        $this->assertFalse(charge_manager::mark_paid_if_covered($charge->id));
    }

    /**
     * A full allocation lets the charge be marked paid.
     *
     * @return void
     */
    public function test_full_allocation_marks_paid(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);

        $this->allocate($charge->id, 100.00);

        $this->assertTrue(charge_manager::mark_paid_if_covered($charge->id));
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);
        $this->assertEquals(0.0, charge_manager::balance($user->id));
    }

    /**
     * A paid charge is reopened once its allocations no longer cover it.
     *
     * @return void
     */
    public function test_reopen_if_uncovered(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);
        $this->allocate($charge->id, 100.00);
        charge_manager::mark_paid_if_covered($charge->id);
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);

        // The allocations are removed (as a refund would), so it reopens.
        $DB->delete_records(charge_manager::ALLOCATION_TABLE, ['chargeid' => $charge->id]);
        $this->assertTrue(charge_manager::reopen_if_uncovered($charge->id));
        $this->assertSame(charge_manager::STATUS_OUTSTANDING, charge_manager::get($charge->id)->status);
    }

    /**
     * A still-covered paid charge is left paid.
     *
     * @return void
     */
    public function test_reopen_keeps_covered_charge_paid(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);
        $this->allocate($charge->id, 100.00);
        charge_manager::mark_paid_if_covered($charge->id);

        $this->assertFalse(charge_manager::reopen_if_uncovered($charge->id));
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);
    }

    /**
     * Outstanding charges are returned oldest due date first for allocation.
     *
     * @return void
     */
    public function test_outstanding_ordered_by_duedate(): void {
        $user = $this->getDataGenerator()->create_user();
        $later  = charge_manager::assess($user->id, 10.00, '', ['duedate' => 2000]);
        $undated = charge_manager::assess($user->id, 10.00);
        $earlier = charge_manager::assess($user->id, 10.00, '', ['duedate' => 1000]);

        $ordered = array_values(charge_manager::get_outstanding_for_user($user->id));

        $this->assertSame((int) $earlier->id, (int) $ordered[0]->id);
        $this->assertSame((int) $later->id, (int) $ordered[1]->id);
        // The undated charge sorts last.
        $this->assertSame((int) $undated->id, (int) $ordered[2]->id);
    }

    /**
     * The kill-switch reflects the fees_enabled setting.
     *
     * @return void
     */
    public function test_is_enabled_reflects_setting(): void {
        $this->assertFalse(charge_manager::is_enabled());
        set_config('fees_enabled', '1', 'local_educheckout_core');
        $this->assertTrue(charge_manager::is_enabled());
    }
}
