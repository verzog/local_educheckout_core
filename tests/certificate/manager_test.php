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
 * Unit tests for the EducheckoutSMS Platform certificate manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests for certificate issuance, rendering, and storage.
 *
 * issue() exercises the built-in PDF engine end to end, so these tests also
 * confirm the engine produces a real PDF document.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\manager
 * @covers     \local_educheckoutsms_core\certificate\builtin_engine
 */
final class manager_test extends \advanced_testcase {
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
     * issue() writes a certificate record and stores a rendered PDF for it.
     *
     * @return void
     */
    public function test_issue_creates_record_and_pdf(): void {
        global $DB;

        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        $cert = manager::issue($user->id, $course->id);

        $this->assertGreaterThan(0, $cert->id);
        $this->assertNotEmpty($cert->code);
        $this->assertTrue(
            $DB->record_exists('local_educheckoutsms_core_certificates', ['id' => $cert->id])
        );

        $file = manager::get_file($cert->id);
        $this->assertNotNull($file);
        $this->assertGreaterThan(0, $file->get_filesize());
        // The built-in engine must produce a real PDF document.
        $this->assertStringStartsWith('%PDF', $file->get_content());
    }

    /**
     * Each issued certificate gets a distinct verification code.
     *
     * @return void
     */
    public function test_issue_generates_unique_codes(): void {
        $user = $this->getDataGenerator()->create_user();

        $first  = manager::issue($user->id);
        $second = manager::issue($user->id);

        $this->assertNotEquals($first->code, $second->code);
    }

    /**
     * A certificate with no associated course still renders and stores.
     *
     * @return void
     */
    public function test_issue_without_course_still_renders(): void {
        $user = $this->getDataGenerator()->create_user();

        $cert = manager::issue($user->id, null);
        $file = manager::get_file($cert->id);

        $this->assertNotNull($file);
        $this->assertStringStartsWith('%PDF', $file->get_content());
    }

    /**
     * get_file() returns null for a certificate id that does not exist.
     *
     * @return void
     */
    public function test_get_file_unknown_returns_null(): void {
        $this->assertNull(manager::get_file(999999));
    }

    /**
     * get_for_user() returns a user's certificates, newest first.
     *
     * @return void
     */
    public function test_get_for_user_newest_first(): void {
        $user  = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();

        $first  = manager::issue($user->id);
        $second = manager::issue($user->id);
        manager::issue($other->id);

        $certs = manager::get_for_user($user->id);

        // Only this user's certificates, ordered by timecreated DESC.
        $this->assertCount(2, $certs);
        $this->assertSame([$second->id, $first->id], array_keys($certs));
        $this->assertEmpty(manager::get_for_user(999999));
    }

    /**
     * Saves a certificate template and returns its id.
     *
     * @param  array $overrides Field values overriding the defaults.
     * @return int              The saved template id.
     */
    private function save_template(array $overrides = []): int {
        return template_manager::save((object) ($overrides + [
            'name'      => 'Template',
            'type'      => template_manager::TYPE_CERTIFICATE,
            'pathway'   => null,
            'isdefault' => 0,
            'enabled'   => 1,
            'bodyhtml'  => '<h1>{{holdername}}</h1>',
            'css'       => '',
        ]));
    }

    /**
     * Issuing with no template stamps a null templateid (fallback layout).
     *
     * @return void
     */
    public function test_issue_without_template_stamps_null(): void {
        $user = $this->getDataGenerator()->create_user();

        $cert = manager::issue($user->id);

        $this->assertNull($cert->templateid);
    }

    /**
     * Issuing records which template rendered the certificate.
     *
     * @return void
     */
    public function test_issue_stamps_default_templateid(): void {
        $user = $this->getDataGenerator()->create_user();
        $templateid = $this->save_template(['isdefault' => 1]);

        $cert = manager::issue($user->id);

        $this->assertSame($templateid, (int) $cert->templateid);
    }

    /**
     * A resolved template with no body falls back and records a null templateid.
     *
     * @return void
     */
    public function test_issue_empty_template_stamps_null(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->save_template(['isdefault' => 1, 'bodyhtml' => '']);

        $cert = manager::issue($user->id);

        // The fallback layout rendered it, so provenance must stay null.
        $this->assertNull($cert->templateid);
        $file = manager::get_file($cert->id);
        $this->assertStringStartsWith('%PDF', $file->get_content());
    }

    /**
     * A pathway-specific template is preferred over the site default at issue.
     *
     * @return void
     */
    public function test_issue_prefers_pathway_template(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->save_template(['isdefault' => 1]);
        $vetid = $this->save_template(['pathway' => 'vet']);

        $cert = manager::issue($user->id, null, 'vet');

        $this->assertSame($vetid, (int) $cert->templateid);
    }

    /**
     * Editing a template never alters an already-issued certificate document.
     *
     * @return void
     */
    public function test_template_edit_does_not_change_issued_pdf(): void {
        $user = $this->getDataGenerator()->create_user();
        $templateid = $this->save_template(['isdefault' => 1]);

        $cert = manager::issue($user->id);
        $before = manager::get_file($cert->id)->get_content();

        // Change the template body after the certificate was issued.
        $template = template_manager::get($templateid);
        $template->bodyhtml = '<h1>Completely different layout</h1>';
        template_manager::save($template);

        $after = manager::get_file($cert->id)->get_content();
        $this->assertSame($before, $after);
    }
}
