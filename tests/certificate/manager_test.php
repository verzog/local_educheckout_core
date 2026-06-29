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
 * Unit tests for the EduCheckout Platform certificate manager.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\certificate;

/**
 * Tests for certificate issuance, rendering, and storage.
 *
 * issue() exercises the built-in PDF engine end to end, so these tests also
 * confirm the engine produces a real PDF document.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckout_core\certificate\manager
 * @covers     \local_educheckout_core\certificate\builtin_engine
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
            $DB->record_exists('local_educheckout_core_certificates', ['id' => $cert->id])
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
}
