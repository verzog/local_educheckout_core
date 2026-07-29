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
 * Unit tests for the built-in certificate engine's HTML composition.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests template rendering, image embedding, and the fallback layout.
 *
 * These assert on build_document_html() (the HTML fed to TCPDF) rather than the
 * PDF bytes, so token substitution and image inlining can be checked directly.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\builtin_engine
 */
final class builtin_engine_test extends \advanced_testcase {
    /** A 1x1 transparent PNG, base64-encoded. */
    const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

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
     * Saves a template and returns its stored record.
     *
     * @param  string $bodyhtml The template body.
     * @param  string $css      Optional CSS.
     * @return \stdClass         The saved template record.
     */
    private function save_template(string $bodyhtml, string $css = ''): \stdClass {
        $id = template_manager::save((object) [
            'name'      => 'Template',
            'type'      => template_manager::TYPE_CERTIFICATE,
            'pathway'   => null,
            'isdefault' => 1,
            'enabled'   => 1,
            'bodyhtml'  => $bodyhtml,
            'css'       => $css,
        ]);

        return template_manager::get($id);
    }

    /**
     * Stores a PNG in a template's image file area.
     *
     * @param  int    $templateid The owning template id.
     * @param  string $filename   The image filename.
     * @return void
     */
    private function seed_image(int $templateid, string $filename = 'logo.png'): void {
        get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'local_educheckoutsms_core',
            'filearea'  => template_manager::FILEAREA,
            'itemid'    => $templateid,
            'filepath'  => '/',
            'filename'  => $filename,
        ], base64_decode(self::PNG_BASE64));
    }

    /**
     * Builds certificate render data around a resolved template.
     *
     * @param  \stdClass|null $template The template, or null for the fallback.
     * @param  array          $overrides Field overrides.
     * @return \stdClass                 The render data object.
     */
    private function render_data(?\stdClass $template, array $overrides = []): \stdClass {
        return (object) ($overrides + [
            'holdername'  => 'Jane Citizen',
            'coursename'  => 'Intro to Testing',
            'code'        => 'ABC123',
            'timecreated' => 1700000000,
            'timeexpiry'  => null,
            'template'    => $template,
        ]);
    }

    /**
     * A template body has its tokens substituted and images inlined.
     *
     * @return void
     */
    public function test_template_body_rendered_with_tokens_and_images(): void {
        $template = $this->save_template(
            '<h1>{{holdername}}</h1><img src="@@PLUGINFILE@@/logo.png" />'
        );
        $this->seed_image((int) $template->id);

        $html = (new builtin_engine())->build_document_html($this->render_data($template));

        $this->assertStringContainsString('Jane Citizen', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    /**
     * An unresolved image placeholder is stripped, not left broken.
     *
     * @return void
     */
    public function test_unresolved_image_placeholder_removed(): void {
        $template = $this->save_template('<img src="@@PLUGINFILE@@/missing.png" />');

        $html = (new builtin_engine())->build_document_html($this->render_data($template));

        $this->assertStringNotContainsString('@@PLUGINFILE@@', $html);
    }

    /**
     * Template CSS is injected as a style block.
     *
     * @return void
     */
    public function test_template_css_injected(): void {
        $template = $this->save_template('<p>{{code}}</p>', '.cert { color: red; }');

        $html = (new builtin_engine())->build_document_html($this->render_data($template));

        $this->assertStringContainsString('<style>', $html);
        $this->assertStringContainsString('.cert { color: red; }', $html);
    }

    /**
     * A pluginfile image referenced from the CSS field is inlined too.
     *
     * @return void
     */
    public function test_css_image_reference_inlined(): void {
        $template = $this->save_template(
            '<p>{{code}}</p>',
            'body { background-image: url(\'@@PLUGINFILE@@/bg.png\'); }'
        );
        $this->seed_image((int) $template->id, 'bg.png');

        $html = (new builtin_engine())->build_document_html($this->render_data($template));

        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $html);
    }

    /**
     * With no template, the hard-coded fallback layout is used.
     *
     * @return void
     */
    public function test_fallback_layout_without_template(): void {
        $html = (new builtin_engine())->build_document_html($this->render_data(null));

        $this->assertStringContainsString('Jane Citizen', $html);
        $this->assertStringContainsString(
            get_string('certificate_awarded_to', 'local_educheckoutsms_core'),
            $html
        );
        $this->assertStringNotContainsString('{{', $html);
    }

    /**
     * A template with an empty body falls back to the hard-coded layout.
     *
     * @return void
     */
    public function test_empty_template_body_falls_back(): void {
        $template = $this->save_template('   ');

        $html = (new builtin_engine())->build_document_html($this->render_data($template));

        $this->assertStringContainsString(
            get_string('certificate_awarded_to', 'local_educheckoutsms_core'),
            $html
        );
    }
}
