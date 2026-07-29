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
 * Stripe webhook processing for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Verifies and applies Stripe webhook events to the payment ledger.
 *
 * Kept separate from the webhook.php endpoint so the whole pipeline —
 * signature verification, deduplication, amount checking, and the ledger
 * transition — is unit testable with locally signed payloads and no network.
 *
 * Trust model: nothing in the event is believed until the signature verifies
 * against the webhook signing secret, and a settlement is only recorded when
 * the event's amount and currency match the ledger row it claims to settle.
 * Deliberately, the payments kill-switch is NOT consulted here: it stops new
 * charges from starting, but money that already moved at Stripe must always
 * be recorded.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class webhook_handler {
    /** Table recording processed events for deduplication and audit. */
    const EVENTS_TABLE = 'local_educheckoutsms_core_stripe_events';

    /**
     * Processes a raw webhook delivery and returns the HTTP outcome.
     *
     * @param  string $payload         The raw request body as Stripe sent it.
     * @param  string $signatureheader The Stripe-Signature header value.
     * @return \stdClass                An object with an HTTP 'status' and a short 'reason'.
     */
    public static function process(string $payload, string $signatureheader): \stdClass {
        $secret = get_config('local_educheckoutsms_core', 'stripe_webhook_secret');
        if (empty($secret)) {
            // Misconfiguration, not a bad request: a 500 makes Stripe retry
            // after the admin sets the signing secret.
            return self::result(500, 'webhook secret not configured');
        }

        self::load_sdk();

        try {
            $event = \Stripe\Webhook::constructEvent($payload, $signatureheader, $secret);
        } catch (\UnexpectedValueException $e) {
            return self::result(400, 'invalid payload');
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            return self::result(400, 'invalid signature');
        }

        if (self::already_processed($event->id)) {
            return self::result(200, 'duplicate event');
        }

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                return self::handle_session_paid($event);
            case 'checkout.session.async_payment_failed':
                return self::handle_session_failed($event);
            case 'charge.refunded':
                return self::handle_charge_refunded($event);
            default:
                // Acknowledged so Stripe stops redelivering; nothing to do.
                return self::result(200, 'event type ignored');
        }
    }

    /**
     * Settles the ledger row a completed checkout session belongs to.
     *
     * @param  \Stripe\Event $event The verified Stripe event.
     * @return \stdClass             The HTTP outcome.
     */
    private static function handle_session_paid(\Stripe\Event $event): \stdClass {
        $session = $event->data->object;

        $payment = self::payment_for_session($session);
        if (!$payment) {
            return self::result(200, 'no matching payment');
        }

        // A completed session with an async payment method is not money yet;
        // the async_payment_succeeded event will follow when it settles.
        if (($session->payment_status ?? '') !== 'paid') {
            return self::result(200, 'payment not settled yet');
        }

        if (!self::session_matches_payment($session, $payment)) {
            // Acknowledged but not settled: redelivery cannot fix a mismatch,
            // and the row stays pending for a human to investigate.
            return self::result(200, 'amount mismatch - not settled');
        }

        manager::mark_paid($payment->id, (string) ($session->payment_intent ?? ''));

        // If this checkout was a licence purchase, grant the term licence now
        // that the money has settled. Fulfilment is idempotent and never throws,
        // so it cannot turn a recorded settlement into a Stripe retry.
        purchase::fulfil_from_session($session);

        // Generate the tax invoice for the settled payment. Idempotent (one
        // invoice per payment) and never throws, for the same reason.
        self::maybe_generate_invoice($payment);

        // If this was a fee payment, apply it to the student's outstanding
        // charges. Idempotent and never throws, for the same reason.
        self::maybe_allocate_fee($payment);

        self::record_event($event, (int) $payment->id);

        return self::result(200, 'payment settled');
    }

    /**
     * Applies a settled fee payment to the student's outstanding charges.
     *
     * The allocator ignores any non-fee payment, so this is safe to call for
     * every settlement. Wrapped so an allocation failure is contained here and
     * never makes a recorded settlement look unprocessed.
     *
     * @param  \stdClass $payment The settled ledger payment.
     * @return void
     */
    private static function maybe_allocate_fee(\stdClass $payment): void {
        try {
            \local_educheckoutsms_core\fee\allocator::allocate_payment((int) $payment->id);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: fee allocation failed for payment ' . $payment->id,
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Marks the ledger row failed when an async payment does not settle.
     *
     * @param  \Stripe\Event $event The verified Stripe event.
     * @return \stdClass             The HTTP outcome.
     */
    private static function handle_session_failed(\Stripe\Event $event): \stdClass {
        $session = $event->data->object;

        $payment = self::payment_for_session($session);
        if (!$payment) {
            return self::result(200, 'no matching payment');
        }

        // The failure path verifies amount and currency exactly like the
        // settlement path, so a coincidentally matching reference from another
        // Checkout integration on the same Stripe account cannot fail this row.
        if (!self::session_matches_payment($session, $payment)) {
            return self::result(200, 'amount mismatch - ignored');
        }

        manager::mark_failed($payment->id);
        self::record_event($event, (int) $payment->id);

        return self::result(200, 'payment marked failed');
    }

    /**
     * Marks the ledger row refunded when its charge is fully refunded.
     *
     * @param  \Stripe\Event $event The verified Stripe event.
     * @return \stdClass             The HTTP outcome.
     */
    private static function handle_charge_refunded(\Stripe\Event $event): \stdClass {
        $charge = $event->data->object;

        // Partial refunds also fire this event; the ledger has a single
        // status, so only a fully refunded charge flips the row.
        if (empty($charge->refunded)) {
            return self::result(200, 'partial refund ignored');
        }

        $paymentintent = (string) ($charge->payment_intent ?? '');
        $payment = $paymentintent !== '' ? manager::get_by_stripe_id($paymentintent) : null;

        if (!$payment) {
            // A refund can arrive before the settlement webhook has attached
            // the PaymentIntent id to the row. The charge carries the ledger
            // id in its metadata (stamped at session creation) for exactly
            // this window, and refunded is terminal, so the late settlement
            // cannot flip the row back to paid afterwards.
            $metaid = (string) ($charge->metadata->paymentid ?? '');
            if ($metaid !== '' && ctype_digit($metaid)) {
                $payment = manager::get((int) $metaid);
            }
        }

        if (!$payment) {
            return self::result(200, 'no matching payment');
        }

        manager::mark_refunded($payment->id);

        // If this payment bought a pathway licence, a refund should also pull
        // that licence rather than leaving it active until its term expires.
        purchase::revoke_from_payment($payment);

        // If this was a fee payment, reverse its allocations so the charges it
        // paid down are reopened and the balance reflects the returned money.
        self::maybe_deallocate_fee($payment);

        self::record_event($event, (int) $payment->id);

        return self::result(200, 'payment refunded');
    }

    /**
     * Reverses a refunded fee payment's allocations, reopening its charges.
     *
     * The allocator ignores any non-fee payment, so this is safe for every
     * refund. Wrapped so a failure is contained and never makes a recorded
     * refund look unprocessed.
     *
     * @param  \stdClass $payment The refunded ledger payment.
     * @return void
     */
    private static function maybe_deallocate_fee(\stdClass $payment): void {
        try {
            \local_educheckoutsms_core\fee\allocator::deallocate_payment((int) $payment->id);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: fee deallocation failed for payment ' . $payment->id,
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Generates the tax invoice for a settled payment when invoicing is on.
     *
     * Guarded by the invoicing kill-switch and wrapped so a rendering or storage
     * failure is contained here: an invoice problem must never make a recorded
     * settlement look unprocessed and trigger a Stripe redelivery.
     *
     * @param  \stdClass $payment The settled ledger payment.
     * @return void
     */
    private static function maybe_generate_invoice(\stdClass $payment): void {
        if (!\local_educheckoutsms_core\invoice\manager::is_enabled()) {
            return;
        }

        try {
            \local_educheckoutsms_core\invoice\manager::generate_for_payment((int) $payment->id);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: invoice generation failed for payment ' . $payment->id,
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Resolves the ledger payment a checkout session was started for.
     *
     * The checkout flow places the ledger payment id in client_reference_id,
     * so no Stripe id needs to be stored before settlement. Only an exactly
     * numeric reference resolves: another integration on the same Stripe
     * account might use references like "123-order", and a loose integer cast
     * would wrongly bind those to ledger row 123.
     *
     * @param  object          $session The event's checkout session object.
     * @return \stdClass|null            The ledger payment, or null if unknown.
     */
    private static function payment_for_session(object $session): ?\stdClass {
        $reference = (string) ($session->client_reference_id ?? '');
        if ($reference === '' || !ctype_digit($reference)) {
            return null;
        }

        return manager::get((int) $reference);
    }

    /**
     * Whether a session's amount and currency match the ledger row exactly.
     *
     * Nothing acts on the event's say-so alone: settlement and failure both
     * require the event to describe the same money the row was recorded for.
     * Absent or malformed values fail closed.
     *
     * @param  object    $session The event's checkout session object.
     * @param  \stdClass $payment The ledger payment record.
     * @return bool               True when amount and currency both match.
     */
    private static function session_matches_payment(object $session, \stdClass $payment): bool {
        $expected = stripe_gateway::minor_units((float) $payment->amount, (string) $payment->currency);
        $amountok = (int) ($session->amount_total ?? -1) === $expected;
        $currencyok = strtolower((string) ($session->currency ?? '')) === strtolower((string) $payment->currency);

        if (!$amountok || !$currencyok) {
            debugging(
                'local_educheckoutsms_core: webhook amount/currency mismatch for payment ' . $payment->id,
                DEBUG_DEVELOPER
            );
        }

        return $amountok && $currencyok;
    }

    /**
     * Whether a Stripe event id has already changed the ledger.
     *
     * @param  string $eventid The Stripe event id (evt_...).
     * @return bool             True when the event was processed before.
     */
    private static function already_processed(string $eventid): bool {
        global $DB;

        return $DB->record_exists(self::EVENTS_TABLE, ['eventid' => $eventid]);
    }

    /**
     * Records a processed event for deduplication and audit.
     *
     * Two simultaneous deliveries of the same event can both pass the
     * already-processed check; the unique index makes the second insert throw,
     * which is swallowed because the ledger transition it raced was an
     * idempotent no-op anyway.
     *
     * @param  \Stripe\Event $event     The processed event.
     * @param  int           $paymentid The ledger payment the event acted on.
     * @return void
     */
    private static function record_event(\Stripe\Event $event, int $paymentid): void {
        global $DB;

        try {
            $DB->insert_record(self::EVENTS_TABLE, (object) [
                'eventid'     => $event->id,
                'eventtype'   => $event->type,
                'paymentid'   => $paymentid,
                'timecreated' => time(),
            ]);
        } catch (\dml_write_exception $e) {
            // Lost a race with a concurrent delivery of the same event.
            debugging(
                'local_educheckoutsms_core: duplicate webhook event insert for ' . $event->id,
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Builds the HTTP outcome object the endpoint returns to Stripe.
     *
     * @param  int    $status The HTTP status code.
     * @param  string $reason A short machine-oriented reason line.
     * @return \stdClass       The outcome object.
     */
    private static function result(int $status, string $reason): \stdClass {
        return (object) [
            'status' => $status,
            'reason' => $reason,
        ];
    }

    /**
     * Loads the vendored Stripe SDK on first use.
     *
     * @return void
     */
    private static function load_sdk(): void {
        require_once(__DIR__ . '/../../thirdparty/stripe-php/init.php');
    }
}
