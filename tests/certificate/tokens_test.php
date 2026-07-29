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
 * Unit tests for certificate template token substitution.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests for the {{token}} substitution helper.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\tokens
 */
final class tokens_test extends \advanced_testcase {
    /**
     * Builds render data for a certificate with the given field overrides.
     *
     * @param  array     $overrides Field values to override the defaults.
     * @return \stdClass            The render data object.
     */
    private function render_data(array $overrides = []): \stdClass {
        return (object) ($overrides + [
            'holdername'  => 'Jane Citizen',
            'coursename'  => 'Intro to Testing',
            'code'        => 'ABC123',
            'timecreated' => 1700000000,
            'timeexpiry'  => null,
        ]);
    }

    /**
     * Every supported token is replaced with its value.
     *
     * @return void
     */
    public function test_supported_tokens_substituted(): void {
        $body = '{{holdername}} / {{coursename}} / {{code}} / {{dateissued}}';

        $out = tokens::substitute($body, $this->render_data());

        $this->assertStringContainsString('Jane Citizen', $out);
        $this->assertStringContainsString('Intro to Testing', $out);
        $this->assertStringContainsString('ABC123', $out);
        $this->assertStringNotContainsString('{{', $out);
    }

    /**
     * Token values carrying markup are escaped, not rendered.
     *
     * @return void
     */
    public function test_token_values_are_escaped(): void {
        $data = $this->render_data(['holdername' => 'Jane <script>alert(1)</script>']);

        $out = tokens::substitute('{{holdername}}', $data);

        $this->assertStringNotContainsString('<script>', $out);
        $this->assertStringContainsString('&lt;script&gt;', $out);
    }

    /**
     * The expiry token is empty when the certificate does not expire.
     *
     * @return void
     */
    public function test_expiry_token_empty_without_expiry(): void {
        $out = tokens::substitute('[{{expirydate}}]', $this->render_data());

        $this->assertSame('[]', $out);
    }

    /**
     * The expiry token renders a date when the certificate expires.
     *
     * @return void
     */
    public function test_expiry_token_present_with_expiry(): void {
        $data = $this->render_data(['timeexpiry' => 1800000000]);

        $out = tokens::substitute('[{{expirydate}}]', $data);

        $this->assertNotSame('[]', $out);
    }

    /**
     * An unknown placeholder is stripped rather than left as literal text.
     *
     * @return void
     */
    public function test_unknown_token_stripped(): void {
        $out = tokens::substitute('start {{bogus}} end', $this->render_data());

        $this->assertSame('start  end', $out);
    }

    /**
     * Token-shaped text inside a value is inert — inserted verbatim, not reprocessed.
     *
     * @return void
     */
    public function test_token_shaped_value_is_inert(): void {
        $data = $this->render_data(['holdername' => 'Ann {{code}} Lee']);

        $out = tokens::substitute('{{holdername}} / {{code}}', $data);

        // The name keeps its literal {{code}} text; only the real token becomes
        // the code. A single pass never re-scans the inserted value.
        $this->assertSame('Ann {{code}} Lee / ABC123', $out);
    }

    /**
     * A value that looks like an unknown token is not stripped.
     *
     * @return void
     */
    public function test_unknown_token_shaped_value_survives(): void {
        $data = $this->render_data(['holdername' => 'Ann {{bogus}} Lee']);

        $out = tokens::substitute('{{holdername}}', $data);

        $this->assertSame('Ann {{bogus}} Lee', $out);
    }
}
