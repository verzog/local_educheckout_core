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
 * Test fixture: a recording fake payment gateway.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * A recording fake gateway so the checkout flow is tested with no network.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
final class fake_gateway implements gateway {
    /** @var bool Whether is_configured() reports ready. */
    public $configured = true;

    /** @var bool Whether create_checkout_session() throws. */
    public $failing = false;

    /** @var bool Whether retrieve_price() throws. */
    public $failprice = false;

    /** @var \stdClass|null The payment record the checkout passed in. */
    public $seenpayment = null;

    /** @var string|null The description the checkout passed in. */
    public $seendescription = null;

    /** @var array The extra metadata the checkout passed in. */
    public $seenmetadata = [];

    /** @var string|null The price id the checkout passed in, if any. */
    public $seencheckoutpriceid = null;

    /** @var string[] Provider ids refund_payment() was called with. */
    public $refunded = [];

    /** @var \stdClass The price retrieve_price() returns. */
    public $price;

    /** @var string|null The price id retrieve_price() was called with. */
    public $seenpriceid = null;

    /**
     * Reports the configured flag.
     *
     * @return bool The configured flag.
     */
    public function is_configured(): bool {
        return $this->configured;
    }

    /**
     * Records the call and returns a fake session, or throws when failing.
     *
     * @param  \stdClass   $payment       The ledger payment record.
     * @param  string      $description   What the customer is paying for.
     * @param  \moodle_url $successurl    Success landing URL.
     * @param  \moodle_url $cancelurl     Cancel landing URL.
     * @param  array       $extrametadata Extra metadata to tag the session with.
     * @param  string|null $priceid       A price id to charge, or null for an inline amount.
     * @return \stdClass                   The fake session (id and url).
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl,
        array $extrametadata = [],
        ?string $priceid = null
    ): \stdClass {
        if ($this->failing) {
            throw new \moodle_exception('error_payment_failed', 'local_educheckoutsms_core');
        }

        $this->seenpayment         = $payment;
        $this->seendescription     = $description;
        $this->seenmetadata        = $extrametadata;
        $this->seencheckoutpriceid = $priceid;

        return (object) [
            'id'  => 'cs_test_fake_1',
            'url' => 'https://checkout.stripe.com/pay/cs_test_fake_1',
        ];
    }

    /**
     * Returns the preset fake price, recording the id it was asked for.
     *
     * @param  string $priceid The provider price id.
     * @return \stdClass         The fake price (amount and currency).
     */
    public function retrieve_price(string $priceid): \stdClass {
        if ($this->failprice) {
            throw new \moodle_exception('error_price_unavailable', 'local_educheckoutsms_core');
        }

        $this->seenpriceid = $priceid;

        return $this->price ?? (object) ['amount' => 50.00, 'currency' => 'AUD'];
    }

    /**
     * Records the refund request, or throws when failing.
     *
     * @param  string $providerid The provider payment id to refund.
     * @return void
     */
    public function refund_payment(string $providerid): void {
        if ($this->failing) {
            throw new \moodle_exception('error_refund_failed', 'local_educheckoutsms_core');
        }

        $this->refunded[] = $providerid;
    }
}
