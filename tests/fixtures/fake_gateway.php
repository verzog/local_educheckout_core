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
 * Test fixture: a recording fake payment gateway.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\payment;

/**
 * A recording fake gateway so the checkout flow is tested with no network.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
final class fake_gateway implements gateway {
    /** @var bool Whether is_configured() reports ready. */
    public $configured = true;

    /** @var bool Whether create_checkout_session() throws. */
    public $failing = false;

    /** @var \stdClass|null The payment record the checkout passed in. */
    public $seenpayment = null;

    /** @var string|null The description the checkout passed in. */
    public $seendescription = null;

    /** @var string[] Provider ids refund_payment() was called with. */
    public $refunded = [];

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
     * @param  \stdClass   $payment     The ledger payment record.
     * @param  string      $description What the customer is paying for.
     * @param  \moodle_url $successurl  Success landing URL.
     * @param  \moodle_url $cancelurl   Cancel landing URL.
     * @return \stdClass                 The fake session (id and url).
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl
    ): \stdClass {
        if ($this->failing) {
            throw new \moodle_exception('error_payment_failed', 'local_educheckout_core');
        }

        $this->seenpayment     = $payment;
        $this->seendescription = $description;

        return (object) [
            'id'  => 'cs_test_fake_1',
            'url' => 'https://checkout.stripe.com/pay/cs_test_fake_1',
        ];
    }

    /**
     * Records the refund request, or throws when failing.
     *
     * @param  string $paymentintentid The provider payment id to refund.
     * @return void
     */
    public function refund_payment(string $paymentintentid): void {
        if ($this->failing) {
            throw new \moodle_exception('error_refund_failed', 'local_educheckout_core');
        }

        $this->refunded[] = $paymentintentid;
    }
}
