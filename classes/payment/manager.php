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
 * Payment ledger for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Records payments and moves them through their lifecycle.
 *
 * This is the ledger layer only: it writes to and reads from
 * local_educheckoutsms_core_payments. Talking to Stripe (checkout, webhooks) is
 * the gateway's job — the gateway calls record() and the mark_* transitions as
 * a charge progresses, so the ledger has no outbound network dependency and is
 * unit-testable on its own.
 *
 * Amounts are stored GST-inclusive in AUD (the Australian convention): the
 * amount is the gross total the customer is charged, and gst is the tax
 * component contained within it — see calculate_gst().
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class manager {
    /** Payment created, not yet settled. */
    const STATUS_PENDING = 'pending';

    /** Payment settled successfully. */
    const STATUS_PAID = 'paid';

    /** A settled payment that was later refunded. */
    const STATUS_REFUNDED = 'refunded';

    /** Payment attempt that did not settle. */
    const STATUS_FAILED = 'failed';

    /** The ledger table. */
    const TABLE = 'local_educheckoutsms_core_payments';

    /** GST rate (per cent) assumed when the setting has never been saved. */
    const DEFAULT_GST_RATE = 10;

    /** A payment for a course/enrolment (the ledger default). */
    const PURPOSE_COURSE = 'course';

    /** A payment that buys or renews a pathway licence. */
    const PURPOSE_LICENCE = 'licence';

    /** A payment that settles one or more of a student's fee charges. */
    const PURPOSE_FEE = 'fee';

    /** Seconds a pending purchase blocks another of the same purpose (30 minutes). */
    const INFLIGHT_SECONDS = 1800;

    /**
     * Records a new payment, computing its GST component from the gross amount.
     *
     * @param  int         $userid          The paying Moodle user.
     * @param  float       $amount          Gross, GST-inclusive amount in the configured currency.
     * @param  string|null $pathway         The pathway the payment relates to, or null for core.
     * @param  string|null $stripepaymentid The Stripe PaymentIntent/Charge id, if known already.
     * @param  string      $status          Initial status; defaults to pending.
     * @param  string      $purpose         What the payment is for; defaults to a course payment.
     * @return \stdClass                     The created payment record (with id).
     */
    public static function record(
        int $userid,
        float $amount,
        ?string $pathway = null,
        ?string $stripepaymentid = null,
        string $status = self::STATUS_PENDING,
        string $purpose = self::PURPOSE_COURSE
    ): \stdClass {
        global $DB;

        $now = time();
        $record = (object) [
            'userid'            => $userid,
            'stripe_payment_id' => $stripepaymentid,
            'amount'            => round($amount, 2),
            'gst'               => self::calculate_gst($amount),
            'currency'          => self::currency(),
            'status'            => $status,
            'pathway'           => $pathway,
            'purpose'           => $purpose,
            'timecreated'       => $now,
            'timemodified'      => $now,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);

        return $record;
    }

    /**
     * Whether a recent still-pending payment of a purpose exists.
     *
     * This is the checkout in-flight lock: before a new purchase is recorded,
     * the caller checks whether an equivalent one is already awaiting settlement,
     * so a double-click, back-submit, or second admin cannot open a second
     * charge. Only pending rows newer than the in-flight window count, so an
     * abandoned checkout stops blocking after that window rather than until the
     * stale-payment sweep runs. A pathway may be given to scope the check (a
     * pathway licence is site-wide, so its lock is per pathway, any user).
     *
     * @param  string      $purpose       The purpose to match (see PURPOSE_* constants).
     * @param  string|null $pathway       The pathway to scope to, or null for any.
     * @param  int|null    $withinseconds How recent a pending row must be; defaults to INFLIGHT_SECONDS.
     * @param  int|null    $userid        The user to scope to, or null for any. Used to make a
     *                                    per-student purpose (a fee payment) block only that student.
     * @return bool                        True when a matching recent pending payment exists.
     */
    public static function has_recent_pending(
        string $purpose,
        ?string $pathway = null,
        ?int $withinseconds = null,
        ?int $userid = null
    ): bool {
        global $DB;

        $params = [
            'status'  => self::STATUS_PENDING,
            'purpose' => $purpose,
            'since'   => time() - ($withinseconds ?? self::INFLIGHT_SECONDS),
        ];
        $select = 'status = :status AND purpose = :purpose AND timecreated >= :since';
        if ($pathway !== null) {
            $select .= ' AND pathway = :pathway';
            $params['pathway'] = $pathway;
        }
        if ($userid !== null) {
            $select .= ' AND userid = :userid';
            $params['userid'] = $userid;
        }

        return $DB->record_exists_select(self::TABLE, $select, $params);
    }

    /**
     * Marks a payment as settled, optionally attaching the settling Stripe id.
     *
     * @param  int         $paymentid       The payment record id.
     * @param  string|null $stripepaymentid The Stripe id that settled the charge, if any.
     * @return void
     */
    public static function mark_paid(int $paymentid, ?string $stripepaymentid = null): void {
        self::set_status($paymentid, self::STATUS_PAID, $stripepaymentid);
    }

    /**
     * Marks a settled payment as refunded.
     *
     * @param  int $paymentid The payment record id.
     * @return void
     */
    public static function mark_refunded(int $paymentid): void {
        self::set_status($paymentid, self::STATUS_REFUNDED);
    }

    /**
     * Marks a payment attempt as failed.
     *
     * @param  int $paymentid The payment record id.
     * @return void
     */
    public static function mark_failed(int $paymentid): void {
        self::set_status($paymentid, self::STATUS_FAILED);
    }

    /**
     * Returns a payment record by id, or null if it does not exist.
     *
     * @param  int             $paymentid The payment record id.
     * @return \stdClass|null              The record, or null.
     */
    public static function get(int $paymentid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $paymentid], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns a payment record by its Stripe id, or null if none matches.
     *
     * The gateway and webhook handler use this to find the ledger row a Stripe
     * event refers to, so a charge is never recorded or settled twice.
     *
     * @param  string          $stripepaymentid The Stripe PaymentIntent/Charge id.
     * @return \stdClass|null                    The record, or null.
     */
    public static function get_by_stripe_id(string $stripepaymentid): ?\stdClass {
        global $DB;

        if ($stripepaymentid === '') {
            return null;
        }

        $record = $DB->get_record(
            self::TABLE,
            ['stripe_payment_id' => $stripepaymentid],
            '*',
            IGNORE_MISSING
        );

        return $record ?: null;
    }

    /**
     * Returns a user's payments, most recent first.
     *
     * @param  int   $userid The Moodle user id.
     * @return array          Payment records keyed by id, newest first.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC');
    }

    /**
     * Returns the GST component contained within a GST-inclusive gross amount.
     *
     * Australian prices are quoted and charged GST-inclusive, so the tax within
     * a gross amount is amount * rate / (100 + rate): at the default 10 per cent
     * a $110.00 charge carries $10.00 of GST. A rate of zero (or unset) yields
     * no GST.
     *
     * @param  float $amount Gross, GST-inclusive amount.
     * @return float          The GST component, rounded to 2 decimal places.
     */
    public static function calculate_gst(float $amount): float {
        $rate = get_config('local_educheckoutsms_core', 'gst_rate');
        if ($rate === false || $rate === '') {
            // The setting has never been saved (fresh install, or config seeded
            // without it), so fall back to the documented default rather than
            // silently recording no GST on every payment. An explicit '0' is
            // honoured as a deliberate GST-free rate.
            $rate = self::DEFAULT_GST_RATE;
        }
        $rate = (float) $rate;
        if ($rate <= 0) {
            return 0.0;
        }

        return round($amount * $rate / (100 + $rate), 2);
    }

    /**
     * Whether the payment subsystem is enabled.
     *
     * This is the kill-switch (CLAUDE.md §8): the checkout flow must refuse to
     * start a charge when it returns false, so a misbehaving integration can be
     * halted from settings without a code change.
     *
     * @return bool True when payments are enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'payments_enabled') === '1';
    }

    /**
     * Returns the configured currency code, defaulting to AUD.
     *
     * Exposed so the purchase flow can confirm a Stripe price is quoted in the
     * same currency the ledger records, before any money moves.
     *
     * @return string The upper-case ISO currency code.
     */
    public static function get_currency(): string {
        return self::currency();
    }

    /**
     * Returns the configured currency code, defaulting to AUD.
     *
     * @return string The upper-case ISO currency code.
     */
    private static function currency(): string {
        $currency = get_config('local_educheckoutsms_core', 'currency');

        return $currency ? strtoupper($currency) : 'AUD';
    }

    /**
     * Updates a payment's status and modified time, optionally its Stripe id.
     *
     * Stripe delivers webhooks out of order and more than once, so this guards
     * the ledger against stale events: only the intended transitions are applied
     * (see can_transition()), and the Stripe id first written — the idempotency
     * key get_by_stripe_id() relies on — is never overwritten by a later id.
     * An event that is not a legal transition is ignored rather than regressing
     * a captured payment.
     *
     * @param  int         $paymentid       The payment record id.
     * @param  string      $status          The requested status.
     * @param  string|null $stripepaymentid A Stripe id to attach if none is set yet.
     * @return void
     */
    private static function set_status(int $paymentid, string $status, ?string $stripepaymentid = null): void {
        global $DB;

        $current = $DB->get_record(
            self::TABLE,
            ['id' => $paymentid],
            'id, status, stripe_payment_id',
            IGNORE_MISSING
        );
        if (!$current) {
            return;
        }

        if (!self::can_transition($current->status, $status)) {
            // Out-of-order or duplicate Stripe event: ignore it so a settled
            // payment is never regressed to failed or pending.
            return;
        }

        $update = (object) [
            'id'           => $paymentid,
            'status'       => $status,
            'timemodified' => time(),
        ];
        // Attach the settling Stripe id only when the row does not already carry
        // one, so the id first used as the idempotency key survives settlement.
        if ($stripepaymentid !== null && $stripepaymentid !== '' && empty($current->stripe_payment_id)) {
            $update->stripe_payment_id = $stripepaymentid;
        }

        $DB->update_record(self::TABLE, $update);
    }

    /**
     * Whether a payment may move from one status to another.
     *
     * Encodes the ledger's state machine: a pending payment may settle or
     * fail, and a failed one may still recover to paid on a Stripe retry.
     * Refunds are accepted from paid, and also from pending or failed —
     * a charge can be refunded before its settlement webhook arrives (or
     * after a stale row was expired), and a refund event proves money moved.
     * Refunded is terminal, so the late settlement cannot then flip the row
     * back to paid. A repeat of the same status is an idempotent no-op, and
     * any other move (notably paid → failed) is rejected as a stale event.
     *
     * @param  string $from The current status.
     * @param  string $to   The requested status.
     * @return bool          True if the transition is permitted.
     */
    private static function can_transition(string $from, string $to): bool {
        if ($from === $to) {
            return true;
        }

        $allowed = [
            self::STATUS_PENDING  => [self::STATUS_PAID, self::STATUS_FAILED, self::STATUS_REFUNDED],
            self::STATUS_FAILED   => [self::STATUS_PAID, self::STATUS_REFUNDED],
            self::STATUS_PAID     => [self::STATUS_REFUNDED],
            self::STATUS_REFUNDED => [],
        ];

        return in_array($to, $allowed[$from] ?? [], true);
    }
}
