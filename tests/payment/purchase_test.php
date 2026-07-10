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
 * Unit tests for the EduCheckout Platform licence purchase flow.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\payment;

use local_educheckout_core\licence_manager;

/**
 * Tests for buying and fulfilling a pathway term licence.
 *
 * The fake gateway fixture stands in for Stripe, so every path here runs with
 * no network access.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckout_core\payment\purchase
 */
final class purchase_test extends \advanced_testcase {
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
     * Resets the database and configures a purchasable pathway before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('payments_enabled', '1', 'local_educheckout_core');
        set_config('currency', 'AUD', 'local_educheckout_core');
        set_config('gst_rate', '10', 'local_educheckout_core');
        set_config('licence_price_vet', 'price_test_vet', 'local_educheckout_core');
    }

    /**
     * Returns a fake gateway preset with a valid AUD price.
     *
     * @param  float  $amount   The price amount in major units.
     * @param  string $currency The price currency.
     * @return fake_gateway       The configured fake gateway.
     */
    private function gateway(float $amount = 50.00, string $currency = 'AUD'): fake_gateway {
        $gateway = new fake_gateway();
        $gateway->price = (object) ['amount' => $amount, 'currency' => $currency];

        return $gateway;
    }

    /**
     * A purchase records a matching ledger row and tags the session.
     *
     * @return void
     */
    public function test_start_records_payment_and_tags_session(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $gateway = $this->gateway(50.00);

        $url = purchase::start('vet', (int) $user->id, $gateway);

        $this->assertInstanceOf(\moodle_url::class, $url);
        $this->assertSame('price_test_vet', $gateway->seenpriceid);
        $this->assertSame(['purchase' => 'licence'], $gateway->seenmetadata);

        $payment = $DB->get_record(manager::TABLE, ['userid' => $user->id]);
        $this->assertNotFalse($payment);
        $this->assertEquals(50.00, $payment->amount);
        $this->assertSame('vet', $payment->pathway);
        $this->assertSame(manager::STATUS_PENDING, $payment->status);
        // Nothing is licensed yet: the grant waits for the settlement webhook.
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * The kill-switch stops a purchase from starting.
     *
     * @return void
     */
    public function test_start_rejected_when_payments_disabled(): void {
        $user = $this->getDataGenerator()->create_user();
        set_config('payments_enabled', '0', 'local_educheckout_core');

        $this->expectException(\moodle_exception::class);
        purchase::start('vet', (int) $user->id, $this->gateway());
    }

    /**
     * A pathway without a configured price cannot be purchased.
     *
     * @return void
     */
    public function test_start_rejected_without_price(): void {
        $user = $this->getDataGenerator()->create_user();
        unset_config('licence_price_vet', 'local_educheckout_core');

        $this->expectException(\moodle_exception::class);
        purchase::start('vet', (int) $user->id, $this->gateway());
    }

    /**
     * An unknown pathway name is refused before any charge.
     *
     * @return void
     */
    public function test_start_rejected_for_unknown_pathway(): void {
        $user = $this->getDataGenerator()->create_user();
        set_config('licence_price_bogus', 'price_x', 'local_educheckout_core');

        $this->expectException(\moodle_exception::class);
        purchase::start('bogus', (int) $user->id, $this->gateway());
    }

    /**
     * A price quoted in another currency is refused, and no row is recorded.
     *
     * @return void
     */
    public function test_start_rejected_on_currency_mismatch(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $gateway = $this->gateway(50.00, 'USD');

        try {
            purchase::start('vet', (int) $user->id, $gateway);
            $this->fail('Expected a currency mismatch exception.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('currency', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records(manager::TABLE, ['userid' => $user->id]));
    }

    /**
     * A gateway failure creating the session marks the recorded row failed.
     *
     * @return void
     */
    public function test_start_marks_payment_failed_on_gateway_error(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $gateway = $this->gateway();
        // The price reads back fine, but creating the session throws.
        $gateway->failing = true;

        try {
            purchase::start('vet', (int) $user->id, $gateway);
            $this->fail('Expected the gateway failure to propagate.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_payment_failed', $e->errorcode);
        }

        $payment = $DB->get_record(manager::TABLE, ['userid' => $user->id]);
        $this->assertSame(manager::STATUS_FAILED, $payment->status);
    }

    /**
     * is_purchasable is true only when enabled, priced, and configured.
     *
     * @return void
     */
    public function test_is_purchasable_requires_all_conditions(): void {
        $gateway = $this->gateway();

        $this->assertTrue(purchase::is_purchasable('vet', $gateway));
        $this->assertFalse(purchase::is_purchasable('he', $gateway));

        set_config('payments_enabled', '0', 'local_educheckout_core');
        $this->assertFalse(purchase::is_purchasable('vet', $gateway));

        set_config('payments_enabled', '1', 'local_educheckout_core');
        $gateway->configured = false;
        $this->assertFalse(purchase::is_purchasable('vet', $gateway));
    }

    /**
     * Fulfilling a settled licence session grants a term licence.
     *
     * @return void
     */
    public function test_fulfil_grants_term_licence(): void {
        $paymentid = $this->paid_payment('vet');

        purchase::fulfil_from_session($this->session('licence', 'vet', (string) $paymentid));

        $this->assertTrue(licence_manager::is_pathway_licensed('vet'));
        $this->assertSame('purchase-' . $paymentid, licence_manager::get_pathway_token('vet'));

        $expiry = licence_manager::get_pathway_expiry('vet');
        $this->assertGreaterThan(time(), $expiry);
        // Twelve months out — comfortably inside a 13-month window.
        $this->assertLessThan(time() + (400 * DAYSECS), $expiry);
    }

    /**
     * A redelivered settlement grants nothing new (idempotent by payment).
     *
     * @return void
     */
    public function test_fulfil_is_idempotent_per_payment(): void {
        $paymentid = $this->paid_payment('vet');
        $session = $this->session('licence', 'vet', (string) $paymentid);
        purchase::fulfil_from_session($session);

        // Pin a recognisable expiry, then redeliver: the matching token short
        // circuits before any re-grant, so the expiry must be left untouched.
        set_config('licence_vet_expires', '999', 'local_educheckout_core');
        purchase::fulfil_from_session($session);

        $this->assertSame(999, licence_manager::get_pathway_expiry('vet'));
    }

    /**
     * A routine (non-licence) settled session grants no licence.
     *
     * @return void
     */
    public function test_fulfil_ignores_non_licence_session(): void {
        $paymentid = $this->paid_payment('vet');

        purchase::fulfil_from_session($this->session('', 'vet', (string) $paymentid));

        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * A licence session whose ledger row is unpaid or missing grants nothing.
     *
     * @return void
     */
    public function test_fulfil_requires_a_paid_ledger_row(): void {
        // A recorded but still-pending row must not yield a licence.
        $user = $this->getDataGenerator()->create_user();
        $pending = manager::record((int) $user->id, 50.00, 'vet');
        purchase::fulfil_from_session($this->session('licence', 'vet', (string) $pending->id));
        $this->assertDebuggingCalled();
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));

        // A reference to a row that does not exist grants nothing either.
        purchase::fulfil_from_session($this->session('licence', 'vet', '999999'));
        $this->assertDebuggingCalled();
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * A settled row recorded for a different pathway does not grant this one.
     *
     * @return void
     */
    public function test_fulfil_requires_matching_pathway(): void {
        $paymentid = $this->paid_payment('he');

        // The session claims 'vet' but the paid row is tagged 'he'.
        purchase::fulfil_from_session($this->session('licence', 'vet', (string) $paymentid));

        $this->assertDebuggingCalled();
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * A licence session naming an unknown pathway grants nothing and logs.
     *
     * @return void
     */
    public function test_fulfil_ignores_unknown_pathway(): void {
        purchase::fulfil_from_session($this->session('licence', 'bogus', '77'));

        $this->assertDebuggingCalled();
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * A licence session with a non-numeric reference grants nothing and logs.
     *
     * @return void
     */
    public function test_fulfil_ignores_non_numeric_reference(): void {
        purchase::fulfil_from_session($this->session('licence', 'vet', 'abc'));

        $this->assertDebuggingCalled();
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * Records a settled ledger payment for a pathway and returns its id.
     *
     * @param  string $pathway The pathway to tag the payment with.
     * @return int             The paid payment id.
     */
    private function paid_payment(string $pathway): int {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record((int) $user->id, 50.00, $pathway);
        manager::mark_paid($payment->id, 'pi_purchase_' . $payment->id);

        return (int) $payment->id;
    }

    /**
     * Builds a checkout session object as the webhook handler would pass it.
     *
     * @param  string $purchase  The purchase marker (metadata->purchase).
     * @param  string $pathway   The pathway (metadata->pathway).
     * @param  string $reference The client_reference_id (ledger payment id).
     * @return \stdClass           The session object.
     */
    private function session(string $purchase, string $pathway, string $reference): \stdClass {
        return (object) [
            'metadata'            => (object) [
                'purchase' => $purchase,
                'pathway'  => $pathway,
            ],
            'client_reference_id' => $reference,
        ];
    }
}
