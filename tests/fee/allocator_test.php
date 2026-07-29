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
 * Unit tests for the EducheckoutSMS Platform fee payment allocator.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Tests for allocating settled fee payments across a student's charges.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\fee\allocator
 */
final class allocator_test extends \advanced_testcase {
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
     * Records a settled fee payment for a student.
     *
     * @param  int   $userid The paying student.
     * @param  float $amount The gross amount.
     * @return \stdClass      The paid fee payment record.
     */
    private function fee_payment(int $userid, float $amount): \stdClass {
        return payment_manager::record(
            $userid,
            $amount,
            null,
            null,
            payment_manager::STATUS_PAID,
            payment_manager::PURPOSE_FEE
        );
    }

    /**
     * A payment pays down charges oldest due date first, marking covered ones paid.
     *
     * @return void
     */
    public function test_allocate_pays_charges_fifo(): void {
        $user = $this->getDataGenerator()->create_user();
        $first  = charge_manager::assess($user->id, 50.00, '', ['duedate' => 1000]);
        $second = charge_manager::assess($user->id, 50.00, '', ['duedate' => 2000]);
        $payment = $this->fee_payment($user->id, 100.00);

        $allocated = allocator::allocate_payment($payment->id);

        $this->assertEquals(100.00, $allocated);
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($first->id)->status);
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($second->id)->status);
        $this->assertEquals(0.0, charge_manager::balance($user->id));
    }

    /**
     * A paid-but-unallocated fee payment is reported, and stops once applied.
     *
     * @return void
     */
    public function test_has_unallocated_paid_fee_payment(): void {
        $user = $this->getDataGenerator()->create_user();

        // No payments at all — nothing awaiting allocation.
        $this->assertFalse(allocator::has_unallocated_paid_fee_payment($user->id));

        charge_manager::assess($user->id, 100.00);
        $payment = $this->fee_payment($user->id, 100.00);

        // Settled but not yet allocated — reported as in flight.
        $this->assertTrue(allocator::has_unallocated_paid_fee_payment($user->id));

        // Once allocated it no longer counts.
        allocator::allocate_payment($payment->id);
        $this->assertFalse(allocator::has_unallocated_paid_fee_payment($user->id));
    }

    /**
     * A payment smaller than the charge leaves it partly paid and outstanding.
     *
     * @return void
     */
    public function test_allocate_partial(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);
        $payment = $this->fee_payment($user->id, 60.00);

        $allocated = allocator::allocate_payment($payment->id);

        $this->assertEquals(60.00, $allocated);
        $this->assertSame(charge_manager::STATUS_OUTSTANDING, charge_manager::get($charge->id)->status);
        $this->assertEquals(40.00, charge_manager::balance($user->id));
    }

    /**
     * Allocation is idempotent: a repeat does not allocate the payment twice.
     *
     * @return void
     */
    public function test_allocate_is_idempotent(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        charge_manager::assess($user->id, 100.00);
        $payment = $this->fee_payment($user->id, 100.00);

        allocator::allocate_payment($payment->id);
        allocator::allocate_payment($payment->id);

        $this->assertSame(
            1,
            $DB->count_records(charge_manager::ALLOCATION_TABLE, ['paymentid' => $payment->id])
        );
    }

    /**
     * Any amount beyond the charges is left unallocated (a credit).
     *
     * @return void
     */
    public function test_allocate_overpayment_leaves_credit(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 50.00);
        $payment = $this->fee_payment($user->id, 80.00);

        $allocated = allocator::allocate_payment($payment->id);

        // Only the charged amount is applied; the surplus stays unallocated.
        $this->assertEquals(50.00, $allocated);
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);
        $this->assertEquals(0.0, charge_manager::balance($user->id));
    }

    /**
     * A non-fee payment is ignored by the allocator.
     *
     * @return void
     */
    public function test_ignores_non_fee_payment(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        charge_manager::assess($user->id, 100.00);
        // A course payment, not a fee payment.
        $payment = payment_manager::record(
            $user->id,
            100.00,
            null,
            null,
            payment_manager::STATUS_PAID,
            payment_manager::PURPOSE_COURSE
        );

        $this->assertEquals(0.0, allocator::allocate_payment($payment->id));
        $this->assertSame(0, $DB->count_records(charge_manager::ALLOCATION_TABLE, ['paymentid' => $payment->id]));
    }

    /**
     * Deallocating a refunded payment reopens the charges it had paid.
     *
     * @return void
     */
    public function test_deallocate_reopens_charges(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);
        $payment = $this->fee_payment($user->id, 100.00);
        allocator::allocate_payment($payment->id);
        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);

        allocator::deallocate_payment($payment->id);

        $this->assertSame(charge_manager::STATUS_OUTSTANDING, charge_manager::get($charge->id)->status);
        $this->assertEquals(100.00, charge_manager::balance($user->id));
        $this->assertSame(0, $DB->count_records(charge_manager::ALLOCATION_TABLE, ['paymentid' => $payment->id]));
    }

    /**
     * allocate_to_charge applies a payment to one named charge.
     *
     * @return void
     */
    public function test_allocate_to_charge_direct(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);
        $payment = $this->fee_payment($user->id, 100.00);

        allocator::allocate_to_charge($payment->id, $charge->id, 100.00);

        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);
        $this->assertEquals(100.00, charge_manager::allocated($charge->id));
    }
}
