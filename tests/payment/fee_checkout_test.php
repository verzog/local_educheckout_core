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
 * Unit tests for the learner "pay my fees" checkout.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

use local_educheckoutsms_core\fee\charge_manager;

/**
 * Tests the fee-balance checkout initiator.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\payment\fee_checkout
 */
final class fee_checkout_test extends \advanced_testcase {
    /**
     * Loads the fake gateway fixture once for every test in this class.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/fake_gateway.php');
    }

    /**
     * Resets the database and enables payments and fees before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('payments_enabled', '1', 'local_educheckoutsms_core');
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        set_config('gst_rate', '10', 'local_educheckoutsms_core');
    }

    /**
     * Assesses two charges for a fresh student and returns the student id.
     *
     * @param  float $first  The first charge amount.
     * @param  float $second The second charge amount.
     * @return int           The student id, owing first + second.
     */
    private function student_owing(float $first = 60.00, float $second = 40.00): int {
        $user = $this->getDataGenerator()->create_user();
        charge_manager::assess($user->id, $first, 'Enrolment fee');
        charge_manager::assess($user->id, $second, 'Materials fee');

        return (int) $user->id;
    }

    /**
     * start() records a fee-purpose payment for the whole balance.
     *
     * @return void
     */
    public function test_start_records_fee_payment_for_balance(): void {
        $userid  = $this->student_owing(60.00, 40.00);
        $gateway = new fake_gateway();

        $url = fee_checkout::start($userid, $gateway);

        $this->assertStringContainsString('cs_test_fake_1', $url->out(false));

        $payment = manager::get($gateway->seenpayment->id);
        $this->assertNotNull($payment);
        $this->assertSame(manager::STATUS_PENDING, $payment->status);
        $this->assertSame(manager::PURPOSE_FEE, $payment->purpose);
        $this->assertEquals($userid, $payment->userid);
        $this->assertEqualsWithDelta(100.00, (float) $payment->amount, 0.001);
        // No pathway on a fee payment, and no Stripe id until settlement.
        $this->assertNull($payment->pathway);
        $this->assertEmpty($payment->stripe_payment_id);
    }

    /**
     * is_available() reflects payments, fees, balance, and gateway readiness.
     *
     * @return void
     */
    public function test_is_available(): void {
        $owing   = $this->student_owing();
        $clear   = (int) $this->getDataGenerator()->create_user()->id;
        $gateway = new fake_gateway();

        $this->assertTrue(fee_checkout::is_available($owing, $gateway));
        // No balance — nothing to pay.
        $this->assertFalse(fee_checkout::is_available($clear, $gateway));

        // Fees off.
        set_config('fees_enabled', '0', 'local_educheckoutsms_core');
        $this->assertFalse(fee_checkout::is_available($owing, $gateway));
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');

        // Payments off.
        set_config('payments_enabled', '0', 'local_educheckoutsms_core');
        $this->assertFalse(fee_checkout::is_available($owing, $gateway));
        set_config('payments_enabled', '1', 'local_educheckoutsms_core');

        // Gateway not configured.
        $unconfigured = new fake_gateway();
        $unconfigured->configured = false;
        $this->assertFalse(fee_checkout::is_available($owing, $unconfigured));
    }

    /**
     * The payments kill-switch refuses a fee checkout and records nothing.
     *
     * @return void
     */
    public function test_start_refuses_when_payments_disabled(): void {
        global $DB;

        set_config('payments_enabled', '0', 'local_educheckoutsms_core');
        $userid = $this->student_owing();

        try {
            fee_checkout::start($userid, new fake_gateway());
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payments_disabled', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE));
    }

    /**
     * The fees kill-switch refuses a fee checkout and records nothing.
     *
     * @return void
     */
    public function test_start_refuses_when_fees_disabled(): void {
        global $DB;

        set_config('fees_enabled', '0', 'local_educheckoutsms_core');
        $userid = $this->student_owing();

        try {
            fee_checkout::start($userid, new fake_gateway());
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payments_disabled', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE));
    }

    /**
     * A student who owes nothing cannot start a checkout.
     *
     * @return void
     */
    public function test_start_refuses_when_nothing_owing(): void {
        global $DB;

        $userid = (int) $this->getDataGenerator()->create_user()->id;

        try {
            fee_checkout::start($userid, new fake_gateway());
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_fee_nothing_owing', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE));
    }

    /**
     * An unconfigured gateway refuses a fee checkout and records nothing.
     *
     * @return void
     */
    public function test_start_refuses_when_gateway_unconfigured(): void {
        global $DB;

        $userid = $this->student_owing();
        $gateway = new fake_gateway();
        $gateway->configured = false;

        try {
            fee_checkout::start($userid, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_stripe_not_configured', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE));
    }

    /**
     * A second checkout is refused while the first is still pending settlement.
     *
     * @return void
     */
    public function test_in_flight_refuses_second_checkout(): void {
        global $DB;

        $userid = $this->student_owing();

        fee_checkout::start($userid, new fake_gateway());

        try {
            fee_checkout::start($userid, new fake_gateway());
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_fee_checkout_in_flight', $e->errorcode);
        }

        // Only the first checkout recorded a ledger row.
        $this->assertSame(1, $DB->count_records(manager::TABLE, ['userid' => $userid]));
    }

    /**
     * A settled fee payment awaiting allocation blocks a second checkout.
     *
     * Guards the window where the webhook has marked a fee payment paid but the
     * allocator has not run yet (or missed its lock): the charges still read as
     * outstanding, so without this guard a second checkout would double-charge.
     *
     * @return void
     */
    public function test_refuses_when_paid_fee_payment_unallocated(): void {
        global $DB;

        $userid = $this->student_owing();

        // A settled fee payment with no allocation rows: money in, not applied.
        manager::record(
            $userid,
            100.00,
            null,
            null,
            manager::STATUS_PAID,
            manager::PURPOSE_FEE
        );

        try {
            fee_checkout::start($userid, new fake_gateway());
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_fee_checkout_in_flight', $e->errorcode);
        }

        // Only the simulated settled payment exists; no second checkout recorded.
        $this->assertSame(1, $DB->count_records(manager::TABLE, ['userid' => $userid]));
    }

    /**
     * A gateway failure marks the just-recorded payment failed.
     *
     * @return void
     */
    public function test_gateway_failure_marks_payment_failed(): void {
        global $DB;

        $userid  = $this->student_owing();
        $gateway = new fake_gateway();
        $gateway->failing = true;

        try {
            fee_checkout::start($userid, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payment_failed', $e->errorcode);
        }

        // The row survives, marked failed, so no orphaned pending row lingers.
        $failed = $DB->get_records(manager::TABLE, ['userid' => $userid]);
        $this->assertCount(1, $failed);
        $this->assertSame(manager::STATUS_FAILED, reset($failed)->status);
    }
}
