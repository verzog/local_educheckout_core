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
 * Refund requests for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Requests a refund of a settled payment from the gateway.
 *
 * Guards, then delegates: the payments kill-switch must be on (CLAUDE.md §8 —
 * refunds are the platform's destructive money action and must be haltable
 * from settings), the row must be settled with a provider id attached, and
 * the gateway must be configured. Deliberately, the ledger row is NOT flipped
 * here — Stripe confirms the refund with a charge.refunded webhook and the
 * webhook handler records it, so the ledger never claims money was returned
 * before the provider actually returned it. Capability enforcement belongs to
 * the calling page.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class refund_service {
    /**
     * Requests a full refund of a settled payment.
     *
     * @param  int          $paymentid The ledger payment id to refund.
     * @param  gateway|null $gateway   Gateway override for tests; defaults to Stripe.
     * @return void
     */
    public static function request(int $paymentid, ?gateway $gateway = null): void {
        if (!manager::is_enabled()) {
            throw new \moodle_exception('error_payments_disabled', 'local_educheckoutsms_core');
        }

        $payment = manager::get($paymentid);
        if (
            !$payment
            || $payment->status !== manager::STATUS_PAID
            || empty($payment->stripe_payment_id)
        ) {
            throw new \moodle_exception('error_refund_not_allowed', 'local_educheckoutsms_core');
        }

        $gateway = $gateway ?? new stripe_gateway();
        if (!$gateway->is_configured()) {
            throw new \moodle_exception('error_stripe_not_configured', 'local_educheckoutsms_core');
        }

        $gateway->refund_payment((string) $payment->stripe_payment_id);
    }
}
