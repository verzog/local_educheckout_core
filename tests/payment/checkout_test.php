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
 * Unit tests for the EducheckoutSMS Platform checkout flow.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Tests for the checkout orchestration.
 *
 * The fake gateway fixture stands in for Stripe, so every path here runs with
 * no network access.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\payment\checkout
 * @covers     \local_educheckoutsms_core\payment\stripe_gateway
 */
final class checkout_test extends \advanced_testcase {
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
     * A successful checkout records the payment and returns the session URL.
     *
     * @return void
     */
    public function test_start_records_payment_and_returns_url(): void {
        $user    = $this->getDataGenerator()->create_user();
        $gateway = new fake_gateway();

        $url = checkout::start($user->id, 110.00, 'Course fee', 'shortcourses', $gateway);

        $this->assertStringContainsString('cs_test_fake_1', $url->out(false));
        $this->assertSame('Course fee', $gateway->seendescription);

        // The gateway saw the recorded payment, so its id reached the metadata.
        $payment = manager::get($gateway->seenpayment->id);
        $this->assertNotNull($payment);
        $this->assertSame(manager::STATUS_PENDING, $payment->status);
        $this->assertEquals($user->id, $payment->userid);
        $this->assertEqualsWithDelta(110.00, (float) $payment->amount, 0.001);
        $this->assertEqualsWithDelta(10.00, (float) $payment->gst, 0.001);
        $this->assertSame('shortcourses', $payment->pathway);

        // Nothing is written to stripe_payment_id at checkout: that column is
        // reserved for the PaymentIntent id the settlement webhook attaches,
        // because refund and charge events reference that id — never the
        // checkout session id.
        $this->assertEmpty($payment->stripe_payment_id);
    }

    /**
     * The kill-switch refuses to start a checkout and records nothing.
     *
     * @return void
     */
    public function test_start_refuses_when_payments_disabled(): void {
        global $DB;

        set_config('payments_enabled', '0', 'local_educheckoutsms_core');
        $user = $this->getDataGenerator()->create_user();

        try {
            checkout::start($user->id, 50.00, 'Course fee', null, new fake_gateway());
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payments_disabled', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE));
    }

    /**
     * An unconfigured gateway refuses to start a checkout.
     *
     * @return void
     */
    public function test_start_refuses_when_gateway_unconfigured(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $gateway = new fake_gateway();
        $gateway->configured = false;

        try {
            checkout::start($user->id, 50.00, 'Course fee', null, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_stripe_not_configured', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE));
    }

    /**
     * A non-positive amount is rejected before anything is recorded.
     *
     * @return void
     */
    public function test_start_rejects_non_positive_amount(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();

        $this->expectException(\invalid_parameter_exception::class);
        try {
            checkout::start($user->id, 0.0, 'Course fee', null, new fake_gateway());
        } finally {
            $this->assertSame(0, $DB->count_records(manager::TABLE));
        }
    }

    /**
     * A gateway failure marks the just-recorded payment as failed.
     *
     * @return void
     */
    public function test_start_marks_payment_failed_on_gateway_error(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $gateway = new fake_gateway();
        $gateway->failing = true;

        try {
            checkout::start($user->id, 75.00, 'Course fee', null, $gateway);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payment_failed', $e->errorcode);
        }

        // The orphaned row is not left pending.
        $records = $DB->get_records(manager::TABLE);
        $this->assertCount(1, $records);
        $this->assertSame(manager::STATUS_FAILED, reset($records)->status);
    }

    /**
     * The Stripe gateway reports unconfigured until both keys are present.
     *
     * @return void
     */
    public function test_stripe_gateway_is_configured(): void {
        $gateway = new stripe_gateway();

        unset_config('stripe_key', 'local_educheckoutsms_core');
        unset_config('stripe_secret', 'local_educheckoutsms_core');
        $this->assertFalse($gateway->is_configured());

        set_config('stripe_key', 'pk_test_123', 'local_educheckoutsms_core');
        $this->assertFalse($gateway->is_configured());

        set_config('stripe_secret', 'sk_test_123', 'local_educheckoutsms_core');
        $this->assertTrue($gateway->is_configured());
    }

    /**
     * Amounts convert to the exact minor units Stripe expects per currency.
     *
     * @return void
     */
    public function test_minor_units_conversion(): void {
        // Two-decimal currencies (the AUD default) convert dollars to cents.
        $this->assertSame(11000, stripe_gateway::minor_units(110.00));
        $this->assertSame(1999, stripe_gateway::minor_units(19.99, 'AUD'));
        $this->assertSame(30, stripe_gateway::minor_units(0.1 + 0.2));
        $this->assertSame(1, stripe_gateway::minor_units(0.01));

        // Zero-decimal currencies are already in their minor unit and must
        // not be multiplied — 500 yen is sent to Stripe as 500, not 50000.
        $this->assertSame(500, stripe_gateway::minor_units(500.0, 'JPY'));
        $this->assertSame(500, stripe_gateway::minor_units(500.0, 'jpy'));
        $this->assertSame(1000, stripe_gateway::minor_units(1000.0, 'KRW'));
    }

    /**
     * Reading a price back inverts the minor-unit conversion per currency.
     *
     * @return void
     */
    public function test_major_units_conversion(): void {
        // Two-decimal currencies convert cents back to dollars.
        $this->assertSame(110.00, stripe_gateway::major_units(11000));
        $this->assertSame(19.99, stripe_gateway::major_units(1999, 'AUD'));
        $this->assertSame(0.01, stripe_gateway::major_units(1));

        // Zero-decimal currencies are already in major units and are not divided.
        $this->assertSame(500.0, stripe_gateway::major_units(500, 'JPY'));
        $this->assertSame(1000.0, stripe_gateway::major_units(1000, 'krw'));
    }
}
