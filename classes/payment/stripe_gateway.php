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
 * Stripe payment gateway for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Gateway implementation backed by the vendored Stripe PHP SDK.
 *
 * This is the only class in the plugin that touches \Stripe\* — everything
 * else depends on the gateway interface. The SDK is loaded lazily, so it is
 * never parsed on ordinary page loads, and provider exceptions are reduced to
 * their class name before logging so no request detail or key material can
 * leak into logs.
 *
 * @package    local_educheckoutsms_core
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
     * Seconds to wait for a connection to Stripe before giving up.
     *
     * Shorter than the SDK's 30-second default: every call here runs inside a
     * user-facing request, so a broken network path should fail fast rather than
     * hold the page open.
     */
    const CONNECT_TIMEOUT = 15;

    /**
     * Seconds to wait for a Stripe response before giving up.
     *
     * Shorter than the SDK's 80-second default. Stripe's own calls complete in
     * well under a second, so a slow response is a fault; failing at 30 seconds
     * keeps a stalled checkout click from hanging the learner's browser. With one
     * retry the worst case is two attempts (~60s), still under the old default.
     */
    const READ_TIMEOUT = 30;

    /**
     * Automatic retries on a transient network failure or 5xx.
     *
     * The SDK default is 0. One retry rides out a single blip; stripe-php stamps
     * a retried POST with an Idempotency-Key, so a retried checkout or refund can
     * never create a duplicate. Kept at 1 so the retry cannot push the worst-case
     * latency past the old single-attempt timeout.
     */
    const MAX_NETWORK_RETRIES = 1;

    /**
     * Whether both Stripe keys are configured.
     *
     * @return bool True when the publishable and secret keys are present.
     */
    public function is_configured(): bool {
        $key    = get_config('local_educheckoutsms_core', 'stripe_key');
        $secret = get_config('local_educheckoutsms_core', 'stripe_secret');

        return !empty($key) && !empty($secret);
    }

    /**
     * Builds a Stripe client configured with the platform's network policy.
     *
     * Applies the shorter connection and read timeouts and the retry count above
     * to every call the gateway makes, so a slow or flaky Stripe fails promptly
     * instead of hanging a request. The retry count is set on the global SDK
     * config because that is what arms the Idempotency-Key on retried writes; the
     * client inherits it. The timeouts are set on the shared cURL client the SDK
     * uses. Both are process-scoped, which under Moodle's per-request model means
     * they apply for this request only.
     *
     * @return \Stripe\StripeClient The configured Stripe client.
     */
    public static function configured_client(): \Stripe\StripeClient {
        \Stripe\Stripe::setMaxNetworkRetries(self::MAX_NETWORK_RETRIES);

        $curl = \Stripe\HttpClient\CurlClient::instance();
        $curl->setConnectTimeout(self::CONNECT_TIMEOUT);
        $curl->setTimeout(self::READ_TIMEOUT);
        \Stripe\ApiRequestor::setHttpClient($curl);

        return new \Stripe\StripeClient(
            get_config('local_educheckoutsms_core', 'stripe_secret')
        );
    }

    /**
     * Creates a Stripe Checkout session for a recorded payment.
     *
     * The customer pays on Stripe's hosted page, so no card data ever touches
     * this plugin. The ledger payment id travels as client_reference_id and
     * metadata, and the returned session id is what the webhook handler will
     * use to find the ledger row again.
     *
     * When a price id is supplied the session charges that Stripe Price
     * directly, so its dashboard-owned product, tax behaviour, and active state
     * apply; otherwise an inline price_data line item is built from the ledger
     * amount. Either way the charged amount matches the amount recorded on the
     * ledger row, so the settlement webhook's amount check still holds.
     *
     * @param  \stdClass   $payment       The ledger payment record (id, amount, currency, ...).
     * @param  string      $description   What the customer is paying for, shown at checkout.
     * @param  \moodle_url $successurl    Where the customer lands after paying.
     * @param  \moodle_url $cancelurl     Where the customer lands after cancelling.
     * @param  array       $extrametadata Extra string metadata to tag the session with.
     * @param  string|null $priceid       A Stripe price id to charge, or null for an inline amount.
     * @return \stdClass                   An object with the Stripe session 'id' and redirect 'url'.
     */
    public function create_checkout_session(
        \stdClass $payment,
        string $description,
        \moodle_url $successurl,
        \moodle_url $cancelurl,
        array $extrametadata = [],
        ?string $priceid = null
    ): \stdClass {
        self::load_sdk();

        // A configured price charges by id so its dashboard product and tax
        // behaviour apply; a bare payment builds an inline amount instead.
        if ($priceid !== null && $priceid !== '') {
            $lineitem = ['price' => $priceid, 'quantity' => 1];
        } else {
            $lineitem = [
                'price_data' => [
                    'currency'     => strtolower($payment->currency),
                    'unit_amount'  => self::minor_units(
                        (float) $payment->amount,
                        (string) $payment->currency
                    ),
                    'product_data' => ['name' => $description],
                ],
                'quantity'   => 1,
            ];
        }

        try {
            $client = self::configured_client();

            $session = $client->checkout->sessions->create([
                'mode'                => 'payment',
                'client_reference_id' => (string) $payment->id,
                'success_url'         => $successurl->out(false),
                'cancel_url'          => $cancelurl->out(false),
                'line_items'          => [$lineitem],
                // Extra metadata is merged first so the ledger's own keys always
                // win: a caller-supplied tag can never overwrite paymentid,
                // userid, or pathway, which settlement and fulfilment rely on.
                'metadata'            => array_merge($extrametadata, [
                    'paymentid' => (string) $payment->id,
                    'userid'    => (string) $payment->userid,
                    'pathway'   => (string) ($payment->pathway ?? ''),
                ]),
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
                'local_educheckoutsms_core: Stripe checkout session creation failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
            throw new \moodle_exception('error_payment_failed', 'local_educheckoutsms_core');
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
            $client = self::configured_client();
            $client->refunds->create(self::refund_params($providerid));
        } catch (\Throwable $e) {
            // Log only the exception class: Stripe messages can echo request
            // detail, and nothing sensitive may reach the logs.
            debugging(
                'local_educheckoutsms_core: Stripe refund request failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
            throw new \moodle_exception('error_refund_failed', 'local_educheckoutsms_core');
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
     * Retrieves a Stripe Price and returns its amount in major units.
     *
     * The administrator owns the price in the Stripe dashboard; the plugin
     * only reads it so the ledger records a matching amount. Prices without a
     * fixed unit amount (tiered or usage-based) cannot be mirrored and are
     * rejected. As elsewhere, only the exception class is logged so no request
     * detail or key material can leak.
     *
     * @param  string $priceid The Stripe price id (price_...).
     * @return \stdClass         An object with the major-unit 'amount' (float) and ISO 'currency'.
     */
    public function retrieve_price(string $priceid): \stdClass {
        self::load_sdk();

        try {
            $client = self::configured_client();
            $price = $client->prices->retrieve($priceid, []);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: Stripe price retrieval failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
            throw new \moodle_exception('error_price_unavailable', 'local_educheckoutsms_core');
        }

        $unitamount = $price->unit_amount ?? null;
        $currency = (string) ($price->currency ?? '');
        if ($unitamount === null || $currency === '') {
            throw new \moodle_exception('error_price_unavailable', 'local_educheckoutsms_core');
        }

        return (object) [
            'amount'   => self::major_units((int) $unitamount, $currency),
            'currency' => strtoupper($currency),
        ];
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
     * Converts a provider minor-unit amount back to major units.
     *
     * The inverse of minor_units(): zero-decimal currencies (such as JPY) are
     * already in their major unit and are not divided, while two-decimal
     * currencies (AUD, the platform default) convert cents to dollars. Kept
     * beside minor_units() so the two never diverge.
     *
     * @param  int    $minor    The amount in the currency's minor units.
     * @param  string $currency The ISO currency code the amount is in.
     * @return float           The amount in major units.
     */
    public static function major_units(int $minor, string $currency = 'AUD'): float {
        if (in_array(strtoupper($currency), self::ZERO_DECIMAL_CURRENCIES, true)) {
            return (float) $minor;
        }

        return $minor / 100;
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
