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
 * Payment gateway contract for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Contract every payment gateway implements.
 *
 * The gateway is the only layer that talks to the payment provider; the
 * checkout flow and the ledger depend on this interface, never on provider
 * classes directly. That keeps provider code (the vendored Stripe SDK) behind
 * a single seam, and lets unit tests substitute a fake gateway with no
 * network access.
 *
 * @package    local_educheckoutsms_core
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
     * The optional extra metadata is merged into the session's metadata so a
     * caller can tag the session with its purpose (for example a licence
     * purchase). The core keys the ledger relies on always take precedence, so
     * extra metadata can never overwrite them.
     *
     * When a provider price id is given the session charges that price directly,
     * so the provider's own product, tax behaviour, and active/inactive state
     * apply; otherwise an inline line item is built from the ledger amount.
     *
     * @param  \stdClass   $payment       The ledger payment record (id, amount, currency, ...).
     * @param  string      $description   What the customer is paying for, shown at checkout.
     * @param  \moodle_url $successurl    Where the customer lands after paying.
     * @param  \moodle_url $cancelurl     Where the customer lands after cancelling.
     * @param  array       $extrametadata Extra string metadata to tag the session with.
     * @param  string|null $priceid       A provider price id to charge, or null for an inline amount.
     * @return \stdClass                   An object with the provider session 'id' and redirect 'url'.
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl,
        array $extrametadata = [],
        ?string $priceid = null
    ): \stdClass;

    /**
     * Retrieves a configured provider price so the ledger can mirror its amount.
     *
     * A term-licence purchase charges a price the administrator created in the
     * provider dashboard. The ledger row must record the same amount for the
     * settlement webhook to verify, so the amount and currency are read back
     * here before the payment is recorded.
     *
     * @param  string $priceid The provider price identifier (e.g. price_...).
     * @return \stdClass         An object with the major-unit 'amount' (float) and ISO 'currency'.
     */
    public function retrieve_price(string $priceid): \stdClass;

    /**
     * Requests a full refund of a settled payment at the provider.
     *
     * This only asks the provider to refund; the ledger row is updated when
     * the provider confirms via its refund webhook, never inline.
     *
     * @param  string $providerid The provider payment id to refund.
     * @return void
     */
    public function refund_payment(string $providerid): void;
}
