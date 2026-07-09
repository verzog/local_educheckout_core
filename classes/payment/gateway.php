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
 * Payment gateway contract for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\payment;

/**
 * Contract every payment gateway implements.
 *
 * The gateway is the only layer that talks to the payment provider; the
 * checkout flow and the ledger depend on this interface, never on provider
 * classes directly. That keeps provider code (the vendored Stripe SDK) behind
 * a single seam, and lets unit tests substitute a fake gateway with no
 * network access.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
interface gateway {
    /**
     * Whether the gateway has the configuration it needs to take payments.
     *
     * @return bool True when the required keys/settings are present.
     */
    public function is_configured(): bool;

    /**
     * Creates a hosted checkout session for a recorded payment.
     *
     * @param  \stdClass   $payment     The ledger payment record (id, amount, currency, ...).
     * @param  string      $description What the customer is paying for, shown at checkout.
     * @param  \moodle_url $successurl  Where the customer lands after paying.
     * @param  \moodle_url $cancelurl   Where the customer lands after cancelling.
     * @return \stdClass                 An object with the provider session 'id' and redirect 'url'.
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl
    ): \stdClass;

    /**
     * Requests a full refund of a settled payment at the provider.
     *
     * This only asks the provider to refund; the ledger row is updated when
     * the provider confirms via its refund webhook, never inline.
     *
     * @param  string $paymentintentid The provider payment id to refund.
     * @return void
     */
    public function refund_payment(string $paymentintentid): void;
}
