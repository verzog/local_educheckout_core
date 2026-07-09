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
 * Stripe payment gateway for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\payment;

/**
 * Gateway implementation backed by the vendored Stripe PHP SDK.
 *
 * This is the only class in the plugin that touches \Stripe\* — everything
 * else depends on the gateway interface. The SDK is loaded lazily, so it is
 * never parsed on ordinary page loads, and provider exceptions are reduced to
 * their class name before logging so no request detail or key material can
 * leak into logs.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class stripe_gateway implements gateway {
    /**
     * Currencies Stripe treats as zero-decimal: amounts are sent as whole
     * units, not multiplied into cents. Per https://docs.stripe.com/currencies.
     */
    const ZERO_DECIMAL_CURRENCIES = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
        'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    /**
     * Whether both Stripe keys are configured.
     *
     * @return bool True when the publishable and secret keys are present.
     */
    public function is_configured(): bool {
        $key    = get_config('local_educheckout_core', 'stripe_key');
        $secret = get_config('local_educheckout_core', 'stripe_secret');

        return !empty($key) && !empty($secret);
    }

    /**
     * Creates a Stripe Checkout session for a recorded payment.
     *
     * The customer pays on Stripe's hosted page, so no card data ever touches
     * this plugin. The ledger payment id travels as client_reference_id and
     * metadata, and the returned session id is what the webhook handler will
     * use to find the ledger row again.
     *
     * @param  \stdClass   $payment     The ledger payment record (id, amount, currency, ...).
     * @param  string      $description What the customer is paying for, shown at checkout.
     * @param  \moodle_url $successurl  Where the customer lands after paying.
     * @param  \moodle_url $cancelurl   Where the customer lands after cancelling.
     * @return \stdClass                 An object with the Stripe session 'id' and redirect 'url'.
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl
    ): \stdClass {
        self::load_sdk();

        try {
            $client = new \Stripe\StripeClient(
                get_config('local_educheckout_core', 'stripe_secret')
            );

            $session = $client->checkout->sessions->create([
                'mode'                => 'payment',
                'client_reference_id' => (string) $payment->id,
                'success_url'         => $successurl->out(false),
                'cancel_url'          => $cancelurl->out(false),
                'line_items'          => [
                    [
                        'price_data' => [
                            'currency'     => strtolower($payment->currency),
                            'unit_amount'  => self::minor_units(
                                (float) $payment->amount,
                                (string) $payment->currency
                            ),
                            'product_data' => ['name' => $description],
                        ],
                        'quantity'   => 1,
                    ],
                ],
                'metadata'            => [
                    'paymentid' => (string) $payment->id,
                    'userid'    => (string) $payment->userid,
                    'pathway'   => (string) ($payment->pathway ?? ''),
                ],
                // Stamp the PaymentIntent (and so its charges) with the ledger
                // id too: refund webhooks reference the charge, and this lets
                // the handler resolve the row even before settlement attaches
                // the PaymentIntent id to it.
                'payment_intent_data' => [
                    'metadata' => [
                        'paymentid' => (string) $payment->id,
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            // Log only the exception class: Stripe messages can echo request
            // detail, and nothing sensitive may reach the logs.
            debugging(
                'local_educheckout_core: Stripe checkout session creation failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
            throw new \moodle_exception('error_payment_failed', 'local_educheckout_core');
        }

        return (object) [
            'id'  => $session->id,
            'url' => $session->url,
        ];
    }

    /**
     * Requests a full refund of a settled payment at Stripe.
     *
     * Only the request is made here; the ledger row flips to refunded when
     * Stripe confirms with a charge.refunded webhook, so a failed or partial
     * refund can never leave the ledger claiming money that was not returned.
     *
     * @param  string $providerid The PaymentIntent or Charge id to refund.
     * @return void
     */
    public function refund_payment(string $providerid): void {
        self::load_sdk();

        try {
            $client = new \Stripe\StripeClient(
                get_config('local_educheckout_core', 'stripe_secret')
            );
            $client->refunds->create(self::refund_params($providerid));
        } catch (\Throwable $e) {
            // Log only the exception class: Stripe messages can echo request
            // detail, and nothing sensitive may reach the logs.
            debugging(
                'local_educheckout_core: Stripe refund request failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
            throw new \moodle_exception('error_refund_failed', 'local_educheckout_core');
        }
    }

    /**
     * Builds the refund request parameters for a stored provider id.
     *
     * The ledger's stripe_payment_id may hold either a PaymentIntent or a
     * Charge id, and Stripe requires each in a different parameter — a ch_
     * value sent as payment_intent is rejected. Public and pure so the
     * branching is unit testable.
     *
     * @param  string $providerid The stored PaymentIntent or Charge id.
     * @return array               The parameters for the refunds API call.
     */
    public static function refund_params(string $providerid): array {
        if (strpos($providerid, 'ch_') === 0) {
            return ['charge' => $providerid];
        }

        return ['payment_intent' => $providerid];
    }

    /**
     * Converts a decimal currency amount to the minor units Stripe expects.
     *
     * For two-decimal currencies (AUD, the platform default) this is dollars
     * to cents; for Stripe's zero-decimal currencies (such as JPY) the amount
     * is already in its minor unit and must not be multiplied. Kept as the
     * single conversion point so floating-point handling cannot diverge
     * between call sites.
     *
     * @param  float  $amount   The amount in major units (dollars).
     * @param  string $currency The ISO currency code the amount is in.
     * @return int              The amount in the currency's minor units.
     */
    public static function minor_units(float $amount, string $currency = 'AUD'): int {
        if (in_array(strtoupper($currency), self::ZERO_DECIMAL_CURRENCIES, true)) {
            return (int) round($amount);
        }

        return (int) round($amount * 100);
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
