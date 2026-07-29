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
 * Unit tests for the certificate template store and resolver.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests for template resolution, default management, and deletion.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\template_manager
 */
final class template_manager_test extends \advanced_testcase {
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
     * Saves a template with sensible defaults, returning its id.
     *
     * @param  array $overrides Field values overriding the defaults.
     * @return int              The saved template id.
     */
    private function make(array $overrides = []): int {
        return template_manager::save((object) ($overrides + [
            'name'     => 'Template',
            'type'     => template_manager::TYPE_CERTIFICATE,
            'pathway'  => null,
            'isdefault' => 0,
            'enabled'  => 1,
            'bodyhtml' => '<p>{{holdername}}</p>',
            'css'      => '',
        ]));
    }

    /**
     * A pathway template wins, then the site default, then nothing.
     *
     * @return void
     */
    public function test_resolve_precedence(): void {
        $this->assertNull(template_manager::resolve('vet'));
        $this->assertNull(template_manager::resolve(null));

        $defaultid = $this->make(['isdefault' => 1]);
        $this->assertEquals($defaultid, template_manager::resolve(null)->id);
        $this->assertEquals($defaultid, template_manager::resolve('vet')->id);

        $vetid = $this->make(['pathway' => 'vet']);
        $this->assertEquals($vetid, template_manager::resolve('vet')->id);
        $this->assertEquals($defaultid, template_manager::resolve('he')->id);
        $this->assertEquals($defaultid, template_manager::resolve(null)->id);
    }

    /**
     * A disabled template is never resolved.
     *
     * @return void
     */
    public function test_disabled_template_not_resolved(): void {
        $this->make(['isdefault' => 1, 'enabled' => 0]);

        $this->assertNull(template_manager::resolve(null));
    }

    /**
     * Saving a second default clears the flag on the first.
     *
     * @return void
     */
    public function test_save_keeps_single_default(): void {
        $first  = $this->make(['isdefault' => 1]);
        $second = $this->make(['isdefault' => 1]);

        $this->assertEquals(0, template_manager::get($first)->isdefault);
        $this->assertEquals(1, template_manager::get($second)->isdefault);
    }

    /**
     * Templates of different types resolve independently.
     *
     * @return void
     */
    public function test_type_isolation(): void {
        $transcriptid = $this->make([
            'type'      => template_manager::TYPE_TRANSCRIPT,
            'isdefault' => 1,
        ]);

        $this->assertNull(
            template_manager::resolve(null, template_manager::TYPE_CERTIFICATE)
        );
        $this->assertEquals(
            $transcriptid,
            template_manager::resolve(null, template_manager::TYPE_TRANSCRIPT)->id
        );
    }

    /**
     * A pathway-scoped template cannot become the site-wide default.
     *
     * @return void
     */
    public function test_scoped_template_cannot_be_default(): void {
        // Saved with both a pathway and the default flag: the flag is dropped.
        $scopedid = $this->make(['pathway' => 'vet', 'isdefault' => 1]);
        $this->assertEquals(0, template_manager::get($scopedid)->isdefault);

        // It must not leak in as the fallback for another pathway or site-wide.
        $this->assertNull(template_manager::resolve('he'));
        $this->assertNull(template_manager::resolve(null));

        // It is still used for its own pathway.
        $this->assertEquals($scopedid, template_manager::resolve('vet')->id);
    }

    /**
     * is_renderable() is true only for a template with a non-empty body.
     *
     * @return void
     */
    public function test_is_renderable(): void {
        $this->assertFalse(template_manager::is_renderable(null));
        $this->assertFalse(template_manager::is_renderable((object) ['bodyhtml' => '   ']));
        $this->assertFalse(template_manager::is_renderable((object) ['bodyhtml' => null]));
        $this->assertTrue(template_manager::is_renderable((object) ['bodyhtml' => '<p>Hi</p>']));
    }

    /**
     * Deleting a template removes its record and its embedded images.
     *
     * @return void
     */
    public function test_delete_removes_record_and_files(): void {
        $id = $this->make();

        get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'local_educheckoutsms_core',
            'filearea'  => template_manager::FILEAREA,
            'itemid'    => $id,
            'filepath'  => '/',
            'filename'  => 'logo.png',
        ], 'not-really-a-png');

        template_manager::delete($id);

        $this->assertNull(template_manager::get($id));
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            template_manager::FILEAREA,
            $id,
            'id',
            false
        );
        $this->assertEmpty($files);
    }
}
