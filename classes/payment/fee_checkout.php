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
 * Learner-facing "pay my fees" checkout for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

use local_educheckoutsms_core\fee\allocator;
use local_educheckoutsms_core\fee\charge_manager;

/**
 * Starts a hosted checkout that pays down a student's outstanding fee balance.
 *
 * This is the buy side of the receivables ledger: a student pays their own
 * outstanding charges. It records a fee-purpose ledger row for the balance and
 * hands back the hosted checkout URL. Settlement is asynchronous — the existing
 * webhook handler marks the row paid and the allocator applies it across the
 * student's charges in due order, so nothing here touches the charges directly.
 *
 * It reuses the reviewed one-off checkout plumbing (record → session → return
 * URL); the only fee-specific surface is reading the live balance and a
 * per-student in-flight lock so a double-click cannot open two charges.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class fee_checkout {
    /**
     * Whether the logged-in student can pay fees online right now.
     *
     * True only when payments and fees are both enabled, the gateway is ready,
     * and the student actually owes something — so the Pay control is only shown
     * when a click would reach the gateway and settle a real balance.
     *
     * @param  int          $userid  The student.
     * @param  gateway|null $gateway Gateway override for tests; defaults to Stripe.
     * @return bool                  True when a fee checkout can be started.
     */
    public static function is_available(int $userid, ?gateway $gateway = null): bool {
        if (!manager::is_enabled() || !charge_manager::is_enabled()) {
            return false;
        }
        if (charge_manager::balance($userid) <= 0) {
            return false;
        }

        $gateway = $gateway ?? new stripe_gateway();

        return $gateway->is_configured();
    }

    /**
     * Starts a checkout for the student's whole outstanding fee balance.
     *
     * The amount is the live balance read here at checkout time; recording the
     * balance means an admin waiving a charge before settlement simply leaves
     * the surplus unallocated rather than mischarging. On gateway failure the
     * just-recorded payment is marked failed before the exception propagates.
     *
     * @param  int             $userid     The paying student.
     * @param  gateway|null    $gateway    Gateway override for tests; defaults to Stripe.
     * @param  \moodle_url|null $successurl Success landing override; defaults to payment_return.php.
     * @param  \moodle_url|null $cancelurl  Cancel landing override; defaults to payment_return.php.
     * @return \moodle_url                  The hosted checkout URL to redirect to.
     * @throws \moodle_exception            If payments/fees are off, nothing is owed, or the gateway fails.
     */
    public static function start(
        int $userid,
        ?gateway $gateway = null,
        ?\moodle_url $successurl = null,
        ?\moodle_url $cancelurl = null
    ): \moodle_url {
        if (!manager::is_enabled() || !charge_manager::is_enabled()) {
            throw new \moodle_exception('error_payments_disabled', 'local_educheckoutsms_core');
        }

        $gateway = $gateway ?? new stripe_gateway();
        if (!$gateway->is_configured()) {
            throw new \moodle_exception('error_stripe_not_configured', 'local_educheckoutsms_core');
        }

        $successurl = $successurl ?? new \moodle_url(
            '/local/educheckoutsms_core/payment_return.php',
            ['status' => 'success']
        );
        $cancelurl = $cancelurl ?? new \moodle_url(
            '/local/educheckoutsms_core/payment_return.php',
            ['status' => 'cancelled']
        );

        // Serialise against the allocator using its per-student lock, so a
        // checkout cannot read the balance and record a row while a settled fee
        // payment for this student is mid-allocation. Holding the same lock makes
        // the in-progress check, the balance read, and the record() below one
        // critical section; failing to acquire it means work is already running
        // for this student.
        $lock = allocator::acquire_user_lock($userid);
        if (!$lock) {
            throw new \moodle_exception('error_fee_checkout_in_flight', 'local_educheckoutsms_core');
        }

        try {
            // Refuse while any fee payment for this student is still in flight —
            // a pending checkout session that can still be paid, or a settled
            // payment whose allocation has not run yet — because a second checkout
            // would charge a balance that is already being paid.
            if (self::has_payment_in_progress($userid)) {
                throw new \moodle_exception('error_fee_checkout_in_flight', 'local_educheckoutsms_core');
            }

            $amount = charge_manager::balance($userid);
            if ($amount <= 0) {
                throw new \moodle_exception('error_fee_nothing_owing', 'local_educheckoutsms_core');
            }

            // Tag the ledger row with the fee purpose so the settlement webhook
            // allocates it across the student's charges (see allocator).
            $payment = manager::record(
                $userid,
                $amount,
                null,
                null,
                manager::STATUS_PENDING,
                manager::PURPOSE_FEE
            );
        } finally {
            $lock->release();
        }

        $description = get_string('fee_checkout_desc', 'local_educheckoutsms_core');

        try {
            $session = $gateway->create_checkout_session($payment, $description, $successurl, $cancelurl);
        } catch (\Throwable $e) {
            manager::mark_failed($payment->id);
            throw $e;
        }

        return new \moodle_url($session->url);
    }

    /**
     * Whether a fee payment for this student is already in flight.
     *
     * True when a pending fee checkout still exists whose hosted session can be
     * paid — a Stripe Checkout session stays completable for up to 24 hours, so
     * the pending window matches that lifetime rather than the shorter default —
     * or when a settled fee payment has not yet been allocated to the student's
     * charges. Either means money for this balance is already on the way, so a
     * second checkout would double-charge.
     *
     * @param  int  $userid The student id.
     * @return bool         True when a fee payment is already in flight.
     */
    private static function has_payment_in_progress(int $userid): bool {
        if (manager::has_recent_pending(manager::PURPOSE_FEE, null, DAYSECS, $userid)) {
            return true;
        }

        return allocator::has_unallocated_paid_fee_payment($userid);
    }
}
