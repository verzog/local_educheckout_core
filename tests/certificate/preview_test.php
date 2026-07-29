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
 * Unit tests for certificate template preview rendering.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests that a template preview renders a real PDF from placeholder data.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\preview
 */
final class preview_test extends \advanced_testcase {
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
     * Saves a certificate template and returns its record.
     *
     * @param  string $bodyhtml The template body.
     * @return \stdClass          The stored template.
     */
    private function save_template(string $bodyhtml): \stdClass {
        $id = template_manager::save((object) [
            'name'      => 'Preview',
            'type'      => template_manager::TYPE_CERTIFICATE,
            'pathway'   => null,
            'isdefault' => 0,
            'enabled'   => 1,
            'bodyhtml'  => $bodyhtml,
            'css'       => '',
        ]);

        return template_manager::get($id);
    }

    /**
     * Sample data carries placeholder values and the template to render.
     *
     * @return void
     */
    public function test_sample_data_uses_placeholders(): void {
        $template = $this->save_template('<h1>{{holdername}}</h1>');

        $data = preview::sample_data($template);

        $this->assertSame($template, $data->template);
        $this->assertNotEmpty($data->holdername);
        $this->assertNotEmpty($data->code);
        $this->assertNull($data->timeexpiry);
    }

    /**
     * A template body renders to a real PDF via the built-in engine.
     *
     * @return void
     */
    public function test_render_produces_pdf(): void {
        $template = $this->save_template('<h1>{{holdername}}</h1><p>{{coursename}}</p>');

        $pdf = preview::render($template);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * A template with an empty body still previews via the fallback layout.
     *
     * @return void
     */
    public function test_render_empty_body_falls_back_to_pdf(): void {
        $template = $this->save_template('');

        $pdf = preview::render($template);

        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
