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
 * Unit tests for the EducheckoutSMS Platform refund service.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Tests for refund request guards and gateway delegation.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\payment\refund_service
 */
final class refund_service_test extends \advanced_testcase {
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
     * Resets the database and enables payments before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('payments_enabled', '1', 'local_educheckoutsms_core');
        set_config('gst_rate', '10', 'local_educheckoutsms_core');
    }

    /**
     * A settled payment's refund is delegated to the gateway, ledger untouched.
     *
     * @return void
     */
    public function test_refund_delegates_to_gateway_without_ledger_write(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);
        manager::mark_paid($payment->id, 'pi_refund_me');

        $gateway = new fake_gateway();
        refund_service::request($payment->id, $gateway);

        $this->assertSame(['pi_refund_me'], $gateway->refunded);

        // The ledger flips only when Stripe confirms via charge.refunded —
        // the row must still read paid immediately after the request.
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }

    /**
     * The kill-switch blocks refunds before the gateway is touched.
     *
     * @return void
     */
    public function test_refund_blocked_by_kill_switch(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 50.00);
        manager::mark_paid($payment->id, 'pi_blocked');
        set_config('payments_enabled', '0', 'local_educheckoutsms_core');

        $gateway = new fake_gateway();
        try {
            refund_service::request($payment->id, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payments_disabled', $e->errorcode);
        }

        $this->assertSame([], $gateway->refunded);
    }

    /**
     * Unsettled rows, rows without a provider id, and unknown ids all refuse.
     *
     * @return void
     */
    public function test_refund_requires_settled_payment_with_provider_id(): void {
        $user = $this->getDataGenerator()->create_user();
        $gateway = new fake_gateway();

        // Still pending: no money has settled, nothing to refund.
        $pending = manager::record($user->id, 20.00);
        try {
            refund_service::request($pending->id, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_refund_not_allowed', $e->errorcode);
        }

        // Paid but without a provider id: nothing to reference at Stripe.
        $noid = manager::record($user->id, 20.00);
        manager::mark_paid($noid->id);
        try {
            refund_service::request($noid->id, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_refund_not_allowed', $e->errorcode);
        }

        // Unknown payment id.
        try {
            refund_service::request(999999, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_refund_not_allowed', $e->errorcode);
        }

        $this->assertSame([], $gateway->refunded);
    }

    /**
     * A gateway failure propagates and the ledger stays paid.
     *
     * @return void
     */
    public function test_gateway_failure_propagates(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 75.00);
        manager::mark_paid($payment->id, 'pi_fail_refund');

        $gateway = new fake_gateway();
        $gateway->failing = true;

        try {
            refund_service::request($payment->id, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_refund_failed', $e->errorcode);
        }

        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }

    /**
     * Refund parameters branch on the stored provider id type.
     *
     * @return void
     */
    public function test_refund_params_branch_on_provider_id_type(): void {
        // A PaymentIntent id (the normal case) is sent as payment_intent.
        $this->assertSame(
            ['payment_intent' => 'pi_normal_1'],
            stripe_gateway::refund_params('pi_normal_1')
        );

        // A Charge id must go in the charge parameter — Stripe rejects a ch_
        // value sent as payment_intent.
        $this->assertSame(
            ['charge' => 'ch_legacy_1'],
            stripe_gateway::refund_params('ch_legacy_1')
        );
    }

    /**
     * An unconfigured gateway refuses before any provider call.
     *
     * @return void
     */
    public function test_refund_requires_configured_gateway(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 30.00);
        manager::mark_paid($payment->id, 'pi_unconfigured');

        $gateway = new fake_gateway();
        $gateway->configured = false;

        try {
            refund_service::request($payment->id, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_stripe_not_configured', $e->errorcode);
        }

        $this->assertSame([], $gateway->refunded);
    }
}
