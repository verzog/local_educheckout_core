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
 * Unit tests for the EduCheckout Platform checkout flow.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\payment;

/**
 * A recording fake gateway so the checkout flow is tested with no network.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
final class fake_gateway implements gateway {
    /** @var bool Whether is_configured() reports ready. */
    public $configured = true;

    /** @var bool Whether create_checkout_session() throws. */
    public $failing = false;

    /** @var \stdClass|null The payment record the checkout passed in. */
    public $seenpayment = null;

    /** @var string|null The description the checkout passed in. */
    public $seendescription = null;

    /**
     * Reports the configured flag.
     *
     * @return bool The configured flag.
     */
    public function is_configured(): bool {
        return $this->configured;
    }

    /**
     * Records the call and returns a fake session, or throws when failing.
     *
     * @param  \stdClass   $payment     The ledger payment record.
     * @param  string      $description What the customer is paying for.
     * @param  \moodle_url $successurl  Success landing URL.
     * @param  \moodle_url $cancelurl   Cancel landing URL.
     * @return \stdClass                 The fake session (id and url).
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl
    ): \stdClass {
        if ($this->failing) {
            throw new \moodle_exception('error_payment_failed', 'local_educheckout_core');
        }

        $this->seenpayment     = $payment;
        $this->seendescription = $description;

        return (object) [
            'id'  => 'cs_test_fake_1',
            'url' => 'https://checkout.stripe.com/pay/cs_test_fake_1',
        ];
    }
}

/**
 * Tests for the checkout orchestration.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckout_core\payment\checkout
 * @covers     \local_educheckout_core\payment\stripe_gateway
 */
final class checkout_test extends \advanced_testcase {
    /**
     * Resets the database and enables payments before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('payments_enabled', '1', 'local_educheckout_core');
        set_config('gst_rate', '10', 'local_educheckout_core');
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

        // The ledger row exists, is pending, and carries the session id.
        $payment = manager::get_by_stripe_id('cs_test_fake_1');
        $this->assertNotNull($payment);
        $this->assertSame(manager::STATUS_PENDING, $payment->status);
        $this->assertEquals($user->id, $payment->userid);
        $this->assertEqualsWithDelta(110.00, (float) $payment->amount, 0.001);
        $this->assertEqualsWithDelta(10.00, (float) $payment->gst, 0.001);
        $this->assertSame('shortcourses', $payment->pathway);

        // The gateway saw the recorded payment, so its id reached the metadata.
        $this->assertEquals($payment->id, $gateway->seenpayment->id);
    }

    /**
     * The kill-switch refuses to start a checkout and records nothing.
     *
     * @return void
     */
    public function test_start_refuses_when_payments_disabled(): void {
        global $DB;

        set_config('payments_enabled', '0', 'local_educheckout_core');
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

        unset_config('stripe_key', 'local_educheckout_core');
        unset_config('stripe_secret', 'local_educheckout_core');
        $this->assertFalse($gateway->is_configured());

        set_config('stripe_key', 'pk_test_123', 'local_educheckout_core');
        $this->assertFalse($gateway->is_configured());

        set_config('stripe_secret', 'sk_test_123', 'local_educheckout_core');
        $this->assertTrue($gateway->is_configured());
    }

    /**
     * Dollar amounts convert to the exact minor units Stripe expects.
     *
     * @return void
     */
    public function test_minor_units_conversion(): void {
        $this->assertSame(11000, stripe_gateway::minor_units(110.00));
        $this->assertSame(1999, stripe_gateway::minor_units(19.99));
        $this->assertSame(30, stripe_gateway::minor_units(0.1 + 0.2));
        $this->assertSame(1, stripe_gateway::minor_units(0.01));
    }

    /**
     * attach_stripe_id() sets an id once and never overwrites it.
     *
     * @return void
     */
    public function test_attach_stripe_id_never_overwrites(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 10.00);

        manager::attach_stripe_id($payment->id, 'cs_first');
        $this->assertSame('cs_first', manager::get($payment->id)->stripe_payment_id);

        manager::attach_stripe_id($payment->id, 'cs_second');
        $this->assertSame('cs_first', manager::get($payment->id)->stripe_payment_id);
    }
}
