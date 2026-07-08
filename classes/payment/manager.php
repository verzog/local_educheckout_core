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
 * Payment ledger for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\payment;

/**
 * Records payments and moves them through their lifecycle.
 *
 * This is the ledger layer only: it writes to and reads from
 * local_educheckout_core_payments. Talking to Stripe (checkout, webhooks) is
 * the gateway's job — the gateway calls record() and the mark_* transitions as
 * a charge progresses, so the ledger has no outbound network dependency and is
 * unit-testable on its own.
 *
 * Amounts are stored GST-inclusive in AUD (the Australian convention): the
 * amount is the gross total the customer is charged, and gst is the tax
 * component contained within it — see calculate_gst().
 *
 * @package    local_educheckout_core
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
    const TABLE = 'local_educheckout_core_payments';

    /**
     * Records a new payment, computing its GST component from the gross amount.
     *
     * @param  int         $userid          The paying Moodle user.
     * @param  float       $amount          Gross, GST-inclusive amount in the configured currency.
     * @param  string|null $pathway         The pathway the payment relates to, or null for core.
     * @param  string|null $stripepaymentid The Stripe PaymentIntent/Charge id, if known already.
     * @param  string      $status          Initial status; defaults to pending.
     * @return \stdClass                     The created payment record (with id).
     */
    public static function record(
        int $userid,
        float $amount,
        ?string $pathway = null,
        ?string $stripepaymentid = null,
        string $status = self::STATUS_PENDING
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
            'timecreated'       => $now,
            'timemodified'      => $now,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);

        return $record;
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
        $rate = (float) get_config('local_educheckout_core', 'gst_rate');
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
        return (string) get_config('local_educheckout_core', 'payments_enabled') === '1';
    }

    /**
     * Returns the configured currency code, defaulting to AUD.
     *
     * @return string The upper-case ISO currency code.
     */
    private static function currency(): string {
        $currency = get_config('local_educheckout_core', 'currency');

        return $currency ? strtoupper($currency) : 'AUD';
    }

    /**
     * Updates a payment's status and modified time, optionally its Stripe id.
     *
     * @param  int         $paymentid       The payment record id.
     * @param  string      $status          The new status.
     * @param  string|null $stripepaymentid A Stripe id to attach, or null to leave as is.
     * @return void
     */
    private static function set_status(int $paymentid, string $status, ?string $stripepaymentid = null): void {
        global $DB;

        $update = (object) [
            'id'           => $paymentid,
            'status'       => $status,
            'timemodified' => time(),
        ];
        if ($stripepaymentid !== null) {
            $update->stripe_payment_id = $stripepaymentid;
        }

        $DB->update_record(self::TABLE, $update);
    }
}
