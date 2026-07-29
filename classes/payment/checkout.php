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
 * Checkout flow orchestration for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Starts a hosted checkout for a payment.
 *
 * This is the API pathways (and later the storefront) call to take money:
 * it enforces the payments kill-switch, records the pending ledger row, asks
 * the gateway for a hosted checkout session, and hands back the URL to
 * redirect the customer to. Settlement is asynchronous — the webhook handler
 * (not the browser redirect) moves the ledger row to paid.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class checkout {
    /**
     * Starts a checkout and returns the URL to redirect the customer to.
     *
     * On gateway failure the just-recorded payment is marked failed before the
     * exception propagates, so the ledger never accumulates orphaned pending
     * rows for sessions that were never created.
     *
     * @param  int          $userid      The paying Moodle user.
     * @param  float        $amount      Gross, GST-inclusive amount to charge.
     * @param  string       $description What the customer is paying for.
     * @param  string|null  $pathway     The pathway the payment belongs to, or null for core.
     * @param  gateway|null $gateway     Gateway override for tests; defaults to Stripe.
     * @param  \moodle_url|null $successurl Success landing override; defaults to payment_return.php.
     * @param  \moodle_url|null $cancelurl  Cancel landing override; defaults to payment_return.php.
     * @return \moodle_url               The hosted checkout URL to redirect to.
     */
    public static function start(
        int $userid,
        float $amount,
        string $description,
        ?string $pathway = null,
        ?gateway $gateway = null,
        ?\moodle_url $successurl = null,
        ?\moodle_url $cancelurl = null
    ): \moodle_url {
        if (!manager::is_enabled()) {
            throw new \moodle_exception('error_payments_disabled', 'local_educheckoutsms_core');
        }

        if ($amount <= 0) {
            throw new \invalid_parameter_exception('Payment amount must be greater than zero.');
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

        $payment = manager::record($userid, $amount, $pathway);

        try {
            $session = $gateway->create_checkout_session($payment, $description, $successurl, $cancelurl);
        } catch (\Throwable $e) {
            manager::mark_failed($payment->id);
            throw $e;
        }

        // The ledger payment id travels in the session's client_reference_id
        // and metadata, which is how settlement webhooks find the row again.
        // Deliberately nothing is written to stripe_payment_id here: that
        // column is reserved for the PaymentIntent id attached at settlement,
        // because refund and charge events reference that id — never the
        // checkout session id.
        return new \moodle_url($session->url);
    }
}
