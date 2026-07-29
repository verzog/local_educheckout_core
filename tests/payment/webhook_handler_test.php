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
 * Unit tests for the EducheckoutSMS Platform Stripe webhook handler.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Tests for webhook verification, deduplication, and ledger settlement.
 *
 * Events are signed locally with hash_hmac exactly as Stripe signs real
 * deliveries, so the full pipeline — signature check, amount verification,
 * and ledger transition — runs with no network access.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\payment\webhook_handler
 */
final class webhook_handler_test extends \advanced_testcase {
    /** The webhook signing secret used across these tests. */
    const SECRET = 'whsec_unit_secret';

    /**
     * Resets the database and configures the signing secret before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('stripe_webhook_secret', self::SECRET, 'local_educheckoutsms_core');
        set_config('gst_rate', '10', 'local_educheckoutsms_core');
    }

    /**
     * A verified completed session settles the payment and attaches the PI id.
     *
     * @return void
     */
    public function test_completed_session_settles_payment(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $outcome = $this->deliver($this->session_event('evt_settle_1', $payment->id, 11000));

        $this->assertSame(200, $outcome->status);
        $this->assertSame('payment settled', $outcome->reason);

        $stored = manager::get($payment->id);
        $this->assertSame(manager::STATUS_PAID, $stored->status);
        $this->assertSame('pi_unit_1', $stored->stripe_payment_id);
        $this->assertTrue($DB->record_exists(webhook_handler::EVENTS_TABLE, ['eventid' => 'evt_settle_1']));
    }

    /**
     * A settled payment generates its tax invoice when invoicing is enabled.
     *
     * @return void
     */
    public function test_settlement_generates_invoice_when_enabled(): void {
        set_config('invoicing_enabled', '1', 'local_educheckoutsms_core');
        // Generation requires a seller identity for a valid tax invoice.
        set_config('invoice_business_name', 'Test Co', 'local_educheckoutsms_core');
        set_config('invoice_business_abn', '11 111 111 111', 'local_educheckoutsms_core');

        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $this->deliver($this->session_event('evt_inv_on', $payment->id, 11000));

        $invoice = \local_educheckoutsms_core\invoice\manager::get_by_payment($payment->id);
        $this->assertNotNull($invoice);
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }

    /**
     * With invoicing disabled, settlement records no invoice.
     *
     * @return void
     */
    public function test_settlement_skips_invoice_when_disabled(): void {
        // The invoicing kill-switch defaults off, so no invoice is generated.
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $this->deliver($this->session_event('evt_inv_off', $payment->id, 11000));

        $this->assertNull(\local_educheckoutsms_core\invoice\manager::get_by_payment($payment->id));
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }

    /**
     * A settled fee payment is allocated to the student's outstanding charges.
     *
     * @return void
     */
    public function test_settlement_allocates_fee_payment(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = \local_educheckoutsms_core\fee\charge_manager::assess($user->id, 110.00);
        $payment = manager::record(
            $user->id,
            110.00,
            null,
            null,
            manager::STATUS_PENDING,
            manager::PURPOSE_FEE
        );

        $this->deliver($this->session_event('evt_fee_1', $payment->id, 11000));

        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
        $this->assertSame(
            \local_educheckoutsms_core\fee\charge_manager::STATUS_PAID,
            \local_educheckoutsms_core\fee\charge_manager::get($charge->id)->status
        );
    }

    /**
     * Refunding a settled fee payment reopens the charges it had paid.
     *
     * @return void
     */
    public function test_refund_of_fee_payment_reopens_charges(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = \local_educheckoutsms_core\fee\charge_manager::assess($user->id, 110.00);
        $payment = manager::record(
            $user->id,
            110.00,
            null,
            null,
            manager::STATUS_PENDING,
            manager::PURPOSE_FEE
        );

        // Settle: the fee payment is allocated and the charge flips to paid.
        $this->deliver($this->session_event('evt_fee_settle', $payment->id, 11000));
        $this->assertSame(
            \local_educheckoutsms_core\fee\charge_manager::STATUS_PAID,
            \local_educheckoutsms_core\fee\charge_manager::get($charge->id)->status
        );

        // Refund: the allocation is reversed and the charge reopens.
        $outcome = $this->deliver($this->charge_event('evt_fee_refund', 'pi_unit_1', true));

        $this->assertSame('payment refunded', $outcome->reason);
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($payment->id)->status);
        $this->assertSame(
            \local_educheckoutsms_core\fee\charge_manager::STATUS_OUTSTANDING,
            \local_educheckoutsms_core\fee\charge_manager::get($charge->id)->status
        );
    }

    /**
     * A settled licence-purchase session grants the pathway term licence.
     *
     * @return void
     */
    public function test_licence_purchase_grants_on_settlement(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 50.00, 'vet');

        // The session carries the purchase marker and pathway the checkout set.
        $event = $this->session_event('evt_licence_1', $payment->id, 5000);
        $event['data']['object']['metadata'] = ['purchase' => 'licence', 'pathway' => 'vet'];
        $outcome = $this->deliver($event);

        $this->assertSame('payment settled', $outcome->reason);
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
        $this->assertTrue(\local_educheckoutsms_core\licence_manager::is_pathway_licensed('vet'));
        $this->assertSame(
            'purchase-' . $payment->id,
            \local_educheckoutsms_core\licence_manager::get_pathway_token('vet')
        );
    }

    /**
     * Refunding a settled licence purchase revokes the granted pathway licence.
     *
     * @return void
     */
    public function test_refund_of_licence_purchase_revokes_it(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 50.00, 'vet');

        // Settle the licence purchase: the pathway is granted and the PI id is
        // attached to the row.
        $event = $this->session_event('evt_lic_settle', $payment->id, 5000);
        $event['data']['object']['metadata'] = ['purchase' => 'licence', 'pathway' => 'vet'];
        $this->deliver($event);
        $this->assertTrue(\local_educheckoutsms_core\licence_manager::is_pathway_licensed('vet'));

        // The full refund then flips the row and pulls the licence with it.
        $outcome = $this->deliver($this->charge_event('evt_lic_refund', 'pi_unit_1', true));

        $this->assertSame('payment refunded', $outcome->reason);
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($payment->id)->status);
        $this->assertFalse(\local_educheckoutsms_core\licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * A delivery with a bad signature is rejected and changes nothing.
     *
     * @return void
     */
    public function test_bad_signature_rejected(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $payload = json_encode($this->session_event('evt_forged_1', $payment->id, 11000));
        $time = time();
        $forged = hash_hmac('sha256', $time . '.' . $payload, 'whsec_wrong_secret');

        $outcome = webhook_handler::process($payload, "t={$time},v1={$forged}");

        $this->assertSame(400, $outcome->status);
        $this->assertSame('invalid signature', $outcome->reason);
        $this->assertSame(manager::STATUS_PENDING, manager::get($payment->id)->status);
    }

    /**
     * With no signing secret configured, deliveries are refused outright.
     *
     * @return void
     */
    public function test_unconfigured_secret_returns_500(): void {
        unset_config('stripe_webhook_secret', 'local_educheckoutsms_core');

        $outcome = webhook_handler::process('{}', 't=0,v1=none');

        $this->assertSame(500, $outcome->status);
    }

    /**
     * A session whose amount does not match the ledger row is not settled.
     *
     * @return void
     */
    public function test_amount_mismatch_not_settled(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        // Event claims a lower amount than the row was recorded for.
        $outcome = $this->deliver($this->session_event('evt_bad_amount', $payment->id, 100));

        $this->assertSame(200, $outcome->status);
        $this->assertSame('amount mismatch - not settled', $outcome->reason);
        $this->assertSame(manager::STATUS_PENDING, manager::get($payment->id)->status);
        $this->assertDebuggingCalled();
    }

    /**
     * A session in a different currency than the ledger row is not settled.
     *
     * @return void
     */
    public function test_currency_mismatch_not_settled(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $event = $this->session_event('evt_bad_currency', $payment->id, 11000);
        $event['data']['object']['currency'] = 'usd';
        $outcome = $this->deliver($event);

        $this->assertSame('amount mismatch - not settled', $outcome->reason);
        $this->assertSame(manager::STATUS_PENDING, manager::get($payment->id)->status);
        $this->assertDebuggingCalled();
    }

    /**
     * A session referencing an unknown payment is acknowledged without action.
     *
     * @return void
     */
    public function test_unknown_payment_acknowledged(): void {
        $outcome = $this->deliver($this->session_event('evt_unknown_1', 999999, 11000));

        $this->assertSame(200, $outcome->status);
        $this->assertSame('no matching payment', $outcome->reason);
    }

    /**
     * A redelivered event id is recognised and not processed twice.
     *
     * @return void
     */
    public function test_duplicate_event_is_ignored(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $event = $this->session_event('evt_dup_1', $payment->id, 11000);
        $this->deliver($event);
        $outcome = $this->deliver($event);

        $this->assertSame('duplicate event', $outcome->reason);
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }

    /**
     * A completed session awaiting async settlement is not treated as money.
     *
     * @return void
     */
    public function test_unpaid_session_not_settled(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $event = $this->session_event('evt_async_1', $payment->id, 11000);
        $event['data']['object']['payment_status'] = 'unpaid';
        $outcome = $this->deliver($event);

        $this->assertSame('payment not settled yet', $outcome->reason);
        $this->assertSame(manager::STATUS_PENDING, manager::get($payment->id)->status);
    }

    /**
     * An async payment failure marks the row failed.
     *
     * @return void
     */
    public function test_async_payment_failure_marks_failed(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $event = $this->session_event('evt_async_fail', $payment->id, 11000);
        $event['type'] = 'checkout.session.async_payment_failed';
        $outcome = $this->deliver($event);

        $this->assertSame('payment marked failed', $outcome->reason);
        $this->assertSame(manager::STATUS_FAILED, manager::get($payment->id)->status);
    }

    /**
     * A full refund of the settling charge flips the row to refunded.
     *
     * @return void
     */
    public function test_full_refund_marks_refunded(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);
        manager::mark_paid($payment->id, 'pi_refund_1');

        $outcome = $this->deliver($this->charge_event('evt_refund_1', 'pi_refund_1', true));

        $this->assertSame('payment refunded', $outcome->reason);
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($payment->id)->status);
    }

    /**
     * A partial refund leaves the single-status ledger row paid.
     *
     * @return void
     */
    public function test_partial_refund_ignored(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);
        manager::mark_paid($payment->id, 'pi_partial_1');

        $outcome = $this->deliver($this->charge_event('evt_partial_1', 'pi_partial_1', false));

        $this->assertSame('partial refund ignored', $outcome->reason);
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }

    /**
     * A reference that merely starts with a ledger id does not resolve.
     *
     * @return void
     */
    public function test_non_numeric_client_reference_rejected(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        // Another integration on the same Stripe account might use references
        // like "<id>-order"; a loose cast would wrongly bind them to our row.
        $event = $this->session_event('evt_looseref_1', $payment->id, 11000);
        $event['data']['object']['client_reference_id'] = $payment->id . '-order';
        $outcome = $this->deliver($event);

        $this->assertSame('no matching payment', $outcome->reason);
        $this->assertSame(manager::STATUS_PENDING, manager::get($payment->id)->status);
    }

    /**
     * An async failure event must also describe the row's amount and currency.
     *
     * @return void
     */
    public function test_async_failure_requires_matching_amount(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        $event = $this->session_event('evt_failmismatch', $payment->id, 999);
        $event['type'] = 'checkout.session.async_payment_failed';
        $outcome = $this->deliver($event);

        $this->assertSame('amount mismatch - ignored', $outcome->reason);
        $this->assertSame(manager::STATUS_PENDING, manager::get($payment->id)->status);
        $this->assertDebuggingCalled();
    }

    /**
     * A refund arriving before settlement resolves via the charge metadata.
     *
     * @return void
     */
    public function test_refund_before_settlement_resolves_via_metadata(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);

        // No PaymentIntent id is attached yet (settlement has not arrived),
        // so the handler must fall back to the metadata stamped on the charge.
        $refund = $this->charge_event('evt_early_refund', 'pi_early_1', true);
        $refund['data']['object']['metadata'] = ['paymentid' => (string) $payment->id];
        $outcome = $this->deliver($refund);

        $this->assertSame('payment refunded', $outcome->reason);
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($payment->id)->status);

        // The settlement webhook then arrives late: refunded is terminal, so
        // the row must not flip back to paid.
        $this->deliver($this->session_event('evt_late_settle', $payment->id, 11000));
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($payment->id)->status);
    }

    /**
     * Event types outside the handled set are acknowledged and ignored.
     *
     * @return void
     */
    public function test_unhandled_event_type_ignored(): void {
        $outcome = $this->deliver([
            'id'     => 'evt_other_1',
            'object' => 'event',
            'type'   => 'customer.created',
            'data'   => ['object' => ['object' => 'customer']],
        ]);

        $this->assertSame(200, $outcome->status);
        $this->assertSame('event type ignored', $outcome->reason);
    }

    /**
     * Signs an event array the way Stripe signs deliveries and processes it.
     *
     * @param  array $eventdata The event payload as an array.
     * @return \stdClass         The handler outcome.
     */
    private function deliver(array $eventdata): \stdClass {
        $payload = json_encode($eventdata);
        $time = time();
        $signature = hash_hmac('sha256', $time . '.' . $payload, self::SECRET);

        return webhook_handler::process($payload, "t={$time},v1={$signature}");
    }

    /**
     * Builds a checkout.session event payload.
     *
     * @param  string $eventid     The Stripe event id.
     * @param  int    $paymentid   The ledger payment id for client_reference_id.
     * @param  int    $amounttotal The session amount in minor units.
     * @return array                The event payload.
     */
    private function session_event(string $eventid, int $paymentid, int $amounttotal): array {
        return [
            'id'     => $eventid,
            'object' => 'event',
            'type'   => 'checkout.session.completed',
            'data'   => [
                'object' => [
                    'object'              => 'checkout.session',
                    'client_reference_id' => (string) $paymentid,
                    'amount_total'        => $amounttotal,
                    'currency'            => 'aud',
                    'payment_status'      => 'paid',
                    'payment_intent'      => 'pi_unit_1',
                ],
            ],
        ];
    }

    /**
     * Builds a charge.refunded event payload.
     *
     * @param  string $eventid       The Stripe event id.
     * @param  string $paymentintent The PaymentIntent id on the charge.
     * @param  bool   $fullyrefunded Whether the charge is fully refunded.
     * @return array                  The event payload.
     */
    private function charge_event(string $eventid, string $paymentintent, bool $fullyrefunded): array {
        return [
            'id'     => $eventid,
            'object' => 'event',
            'type'   => 'charge.refunded',
            'data'   => [
                'object' => [
                    'object'         => 'charge',
                    'payment_intent' => $paymentintent,
                    'refunded'       => $fullyrefunded,
                ],
            ],
        ];
    }
}
