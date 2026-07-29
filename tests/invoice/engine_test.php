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
 * Unit tests for the EducheckoutSMS Platform invoice engine.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\invoice;

/**
 * Tests for tax-invoice HTML composition and PDF rendering.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\invoice\engine
 */
final class engine_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Builds a sample invoice record for rendering.
     *
     * @param  array $overrides Field values overriding the defaults.
     * @return \stdClass         The invoice record.
     */
    private function sample(array $overrides = []): \stdClass {
        return (object) ($overrides + [
            'id'            => 1,
            'paymentid'     => 1,
            'userid'        => 1,
            'sequence'      => 42,
            'invoicenumber' => 'INV-2026-000042',
            'buyername'     => 'Jamie Buyer',
            'buyeremail'    => 'jamie.buyer@example.com',
            'sellername'    => 'Acme Training Pty Ltd',
            'sellerabn'     => '12 345 678 901',
            'selleraddress' => "1 Example St\nSydney NSW 2000",
            'description'   => 'Course enrolment (VET pathway)',
            'amount'        => 110.00,
            'gst'           => 10.00,
            'currency'      => 'AUD',
            'pathway'       => 'vet',
            'timecreated'   => 1751000000,
        ]);
    }

    /**
     * The composed HTML carries the invoice's key detail.
     *
     * @return void
     */
    public function test_build_html_contains_detail(): void {
        $html = engine::build_html($this->sample());

        $this->assertStringContainsString(get_string('invoice_title', 'local_educheckoutsms_core'), $html);
        $this->assertStringContainsString('INV-2026-000042', $html);
        $this->assertStringContainsString('Jamie Buyer', $html);
        $this->assertStringContainsString('Acme Training Pty Ltd', $html);
        $this->assertStringContainsString('12 345 678 901', $html);
        // The gross total, GST, and net (ex GST) all appear.
        $this->assertStringContainsString('110.00', $html);
        $this->assertStringContainsString('10.00', $html);
        $this->assertStringContainsString('100.00', $html);
    }

    /**
     * Buyer-supplied text is escaped, never emitted as raw markup.
     *
     * The buyer name comes from a snapshot of the user's profile, so a crafted
     * display name must not break out of the document as live HTML.
     *
     * @return void
     */
    public function test_build_html_escapes_values(): void {
        $html = engine::build_html($this->sample(['buyername' => '<script>alert(1)</script>']));

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * A blank seller identity simply omits that block without erroring.
     *
     * @return void
     */
    public function test_build_html_without_seller_identity(): void {
        $html = engine::build_html($this->sample([
            'sellername'    => '',
            'sellerabn'     => '',
            'selleraddress' => '',
        ]));

        $this->assertStringContainsString('INV-2026-000042', $html);
        $this->assertStringNotContainsString(get_string('invoice_seller_abn', 'local_educheckoutsms_core'), $html);
    }

    /**
     * render() produces a real PDF document.
     *
     * @return void
     */
    public function test_render_produces_pdf(): void {
        $pdf = engine::render($this->sample());

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(0, strlen($pdf));
    }
}
