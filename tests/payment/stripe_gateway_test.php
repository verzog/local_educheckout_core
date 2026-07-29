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
 * Unit tests for the Stripe gateway's network configuration.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Tests that the gateway builds a Stripe client with the platform's timeouts.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\payment\stripe_gateway::configured_client
 */
final class stripe_gateway_test extends \advanced_testcase {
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
     * configured_client() applies the shorter timeouts and the retry policy.
     *
     * @return void
     */
    public function test_configured_client_applies_timeouts_and_retries(): void {
        $this->resetAfterTest();
        set_config('stripe_secret', 'sk_test_dummy', 'local_educheckoutsms_core');

        $client = stripe_gateway::configured_client();

        $this->assertInstanceOf(\Stripe\StripeClient::class, $client);
        // The client inherits the retry count armed on the global SDK config.
        $this->assertSame(stripe_gateway::MAX_NETWORK_RETRIES, $client->getMaxNetworkRetries());

        // The shared cURL client carries the platform's shorter timeouts.
        $http = \Stripe\ApiRequestor::httpClient();
        $this->assertSame(stripe_gateway::READ_TIMEOUT, $http->getTimeout());
        $this->assertSame(stripe_gateway::CONNECT_TIMEOUT, $http->getConnectTimeout());

        // Restore the SDK default so later tests see unmodified global state.
        \Stripe\Stripe::setMaxNetworkRetries(0);
    }
}
