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
 * Smoke tests for the vendored Stripe PHP SDK.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Proves the vendored SDK loads cleanly on every supported PHP version.
 *
 * The CI matrix runs PHP 8.2 through 8.4, so these assertions catch an SDK
 * version that no longer parses or that emits deprecation warnings on a newer
 * PHP before it can break a production checkout. The webhook signature check
 * is exercised offline here too — Webhook::constructEvent() is pure crypto,
 * so a signed payload can be built with hash_hmac and verified without any
 * network access.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @coversNothing
 */
final class stripe_sdk_test extends \advanced_testcase {
    /**
     * Loads the vendored SDK once for every test in this class.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../../thirdparty/stripe-php/init.php');
    }

    /**
     * The SDK loads and exposes the classes the payment gateway relies on.
     *
     * @return void
     */
    public function test_sdk_loads_and_exposes_required_classes(): void {
        $this->assertTrue(class_exists(\Stripe\Stripe::class));
        $this->assertTrue(class_exists(\Stripe\StripeClient::class));
        $this->assertTrue(class_exists(\Stripe\Webhook::class));
        $this->assertTrue(class_exists(\Stripe\Checkout\Session::class));
        $this->assertTrue(class_exists(\Stripe\Exception\SignatureVerificationException::class));
    }

    /**
     * The vendored SDK is the pinned version recorded in thirdpartylibs.xml.
     *
     * @return void
     */
    public function test_sdk_is_the_pinned_version(): void {
        $this->assertSame('20.3.0', \Stripe\Stripe::VERSION);
    }

    /**
     * A correctly signed webhook payload verifies offline.
     *
     * @return void
     */
    public function test_webhook_accepts_valid_signature(): void {
        $secret  = 'whsec_test_secret';
        $payload = json_encode(['id' => 'evt_test_1', 'object' => 'event', 'type' => 'payment_intent.succeeded']);
        $now     = time();
        $header  = self::sign($payload, $secret, $now);

        $event = \Stripe\Webhook::constructEvent($payload, $header, $secret);

        $this->assertSame('evt_test_1', $event->id);
        $this->assertSame('payment_intent.succeeded', $event->type);
    }

    /**
     * A tampered payload is rejected.
     *
     * @return void
     */
    public function test_webhook_rejects_tampered_payload(): void {
        $secret  = 'whsec_test_secret';
        $payload = json_encode(['id' => 'evt_test_2', 'object' => 'event']);
        $header  = self::sign($payload, $secret, time());

        $this->expectException(\Stripe\Exception\SignatureVerificationException::class);
        \Stripe\Webhook::constructEvent($payload . 'tampered', $header, $secret);
    }

    /**
     * A signature made with the wrong secret is rejected.
     *
     * @return void
     */
    public function test_webhook_rejects_wrong_secret(): void {
        $payload = json_encode(['id' => 'evt_test_3', 'object' => 'event']);
        $header  = self::sign($payload, 'whsec_wrong_secret', time());

        $this->expectException(\Stripe\Exception\SignatureVerificationException::class);
        \Stripe\Webhook::constructEvent($payload, $header, 'whsec_test_secret');
    }

    /**
     * A stale timestamp outside the tolerance window is rejected (replay guard).
     *
     * @return void
     */
    public function test_webhook_rejects_expired_timestamp(): void {
        $secret  = 'whsec_test_secret';
        $payload = json_encode(['id' => 'evt_test_4', 'object' => 'event']);
        $stale   = time() - 3600;
        $header  = self::sign($payload, $secret, $stale);

        $this->expectException(\Stripe\Exception\SignatureVerificationException::class);
        \Stripe\Webhook::constructEvent($payload, $header, $secret, 300);
    }

    /**
     * Builds a Stripe-Signature header the same way Stripe signs deliveries.
     *
     * @param  string $payload   The raw request body being signed.
     * @param  string $secret    The webhook signing secret.
     * @param  int    $timestamp The signature timestamp.
     * @return string             The Stripe-Signature header value.
     */
    private static function sign(string $payload, string $secret, int $timestamp): string {
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        return "t={$timestamp},v1={$signature}";
    }
}
