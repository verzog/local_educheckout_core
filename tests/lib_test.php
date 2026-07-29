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
 * Unit tests for the EducheckoutSMS Platform lib.php helper functions.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for the public lib.php helper functions.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     ::local_educheckoutsms_core_sync_enrolment
 * @covers     ::local_educheckoutsms_core_verify_certificate
 * @covers     ::local_educheckoutsms_core_extend_navigation_user
 */
final class lib_test extends \advanced_testcase {
    /**
     * Loads lib.php and resets state before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/local/educheckoutsms_core/lib.php');
        $this->resetAfterTest();
    }

    /**
     * sync_enrolment() rejects an invalid user or course and writes nothing.
     *
     * @return void
     */
    public function test_sync_enrolment_rejects_invalid_input(): void {
        global $DB;

        $this->assertFalse(local_educheckoutsms_core_sync_enrolment(0, 5, 0));
        $this->assertFalse(local_educheckoutsms_core_sync_enrolment(10, 1, 0));
        $this->assertFalse(local_educheckoutsms_core_sync_enrolment(10, 0, 0));

        $this->assertEquals(0, $DB->count_records('local_educheckoutsms_core_enrolments'));
    }

    /**
     * sync_enrolment() inserts a new, unclaimed enrolment record.
     *
     * @return void
     */
    public function test_sync_enrolment_creates_record(): void {
        global $DB;

        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        $this->assertTrue(local_educheckoutsms_core_sync_enrolment($user->id, $course->id, 0));

        $record = $DB->get_record(
            'local_educheckoutsms_core_enrolments',
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertNotFalse($record);
        $this->assertSame(0, (int) $record->status);
        $this->assertNull($record->pathway);
    }

    /**
     * A second call for the same pair updates the row in place, not duplicates it.
     *
     * @return void
     */
    public function test_sync_enrolment_updates_existing_record(): void {
        global $DB;

        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        local_educheckoutsms_core_sync_enrolment($user->id, $course->id, 0);
        $this->assertTrue(local_educheckoutsms_core_sync_enrolment($user->id, $course->id, 1));

        $params = ['userid' => $user->id, 'courseid' => $course->id];
        $this->assertEquals(1, $DB->count_records('local_educheckoutsms_core_enrolments', $params));
        $this->assertSame(1, (int) $DB->get_field('local_educheckoutsms_core_enrolments', 'status', $params));
    }

    /**
     * Passing a source string emits a developer-level debug line.
     *
     * @return void
     */
    public function test_sync_enrolment_logs_source(): void {
        $user   = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        $result = local_educheckoutsms_core_sync_enrolment($user->id, $course->id, 0, 'enrol_educheckout');

        $this->assertTrue($result);
        $this->assertDebuggingCalled();
    }

    /**
     * verify_certificate() returns null for an empty or unknown code.
     *
     * @return void
     */
    public function test_verify_certificate_empty_or_unknown(): void {
        $this->assertNull(local_educheckoutsms_core_verify_certificate(''));
        $this->assertNull(local_educheckoutsms_core_verify_certificate('NO-SUCH-CODE'));
    }

    /**
     * verify_certificate() returns the record for a valid, non-expiring code.
     *
     * @return void
     */
    public function test_verify_certificate_valid(): void {
        $this->seed_certificate('CERT-VALID', null);

        $record = local_educheckoutsms_core_verify_certificate('CERT-VALID');

        $this->assertNotNull($record);
        $this->assertSame('CERT-VALID', $record->code);
    }

    /**
     * A certificate with a future expiry is still valid.
     *
     * @return void
     */
    public function test_verify_certificate_future_expiry(): void {
        $this->seed_certificate('CERT-FUTURE', time() + DAYSECS);

        $this->assertNotNull(local_educheckoutsms_core_verify_certificate('CERT-FUTURE'));
    }

    /**
     * A certificate whose expiry has passed is rejected.
     *
     * @return void
     */
    public function test_verify_certificate_expired(): void {
        $this->seed_certificate('CERT-EXPIRED', time() - DAYSECS);

        $this->assertNull(local_educheckoutsms_core_verify_certificate('CERT-EXPIRED'));
    }

    /**
     * The user navigation callback tolerates a non-course (system) context.
     *
     * Core's global navigation passes a system context as $coursecontext when
     * the user navigation is built outside any course (for example a profile
     * page in the system context), so the callback must accept the base context
     * type rather than strictly context_course. This reproduces the reported
     * TypeError: the call must complete without throwing.
     *
     * @return void
     */
    public function test_extend_navigation_user_accepts_system_context(): void {
        $user = $this->getDataGenerator()->create_user();
        $node = new \navigation_node('EducheckoutSMS test');

        $result = local_educheckoutsms_core_extend_navigation_user(
            $node,
            $user,
            \context_user::instance($user->id),
            get_site(),
            \context_system::instance()
        );

        // The callback is a no-op, so reaching here without a TypeError, with a
        // null return, is the regression assertion.
        $this->assertNull($result);
    }

    /**
     * The profile navigation surfaces the learner's own fee and invoice pages.
     *
     * @return void
     */
    public function test_myprofile_navigation_current_user(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $user = $this->getDataGenerator()->create_user();
        $tree = new \core_user\output\myprofile\tree();

        local_educheckoutsms_core_myprofile_navigation($tree, $user, true, null);

        $this->assertArrayHasKey('local_educheckoutsms_core_myfees', $tree->nodes);
        $this->assertArrayHasKey('local_educheckoutsms_core_statement', $tree->nodes);
        $this->assertArrayHasKey('local_educheckoutsms_core_myinvoices', $tree->nodes);
    }

    /**
     * Another user's profile shows none of the learner's fee pages.
     *
     * @return void
     */
    public function test_myprofile_navigation_other_user(): void {
        set_config('fees_enabled', '1', 'local_educheckoutsms_core');
        $user = $this->getDataGenerator()->create_user();
        $tree = new \core_user\output\myprofile\tree();

        local_educheckoutsms_core_myprofile_navigation($tree, $user, false, null);

        $this->assertArrayNotHasKey('local_educheckoutsms_core_myfees', $tree->nodes);
        $this->assertArrayNotHasKey('local_educheckoutsms_core_myinvoices', $tree->nodes);
    }

    /**
     * With fees disabled the fee nodes are hidden, but invoices remain.
     *
     * @return void
     */
    public function test_myprofile_navigation_fees_disabled(): void {
        // Kill-switch left off (default).
        $user = $this->getDataGenerator()->create_user();
        $tree = new \core_user\output\myprofile\tree();

        local_educheckoutsms_core_myprofile_navigation($tree, $user, true, null);

        $this->assertArrayNotHasKey('local_educheckoutsms_core_myfees', $tree->nodes);
        $this->assertArrayNotHasKey('local_educheckoutsms_core_statement', $tree->nodes);
        $this->assertArrayHasKey('local_educheckoutsms_core_myinvoices', $tree->nodes);
    }

    /**
     * Inserts a certificate row with the given code and expiry.
     *
     * @param  string   $code       The verification code.
     * @param  int|null $timeexpiry Expiry timestamp, or null for no expiry.
     * @return void
     */
    private function seed_certificate(string $code, ?int $timeexpiry): void {
        global $DB;

        $DB->insert_record('local_educheckoutsms_core_certificates', (object) [
            'userid'      => 1,
            'code'        => $code,
            'timecreated' => time(),
            'timeexpiry'  => $timeexpiry,
        ]);
    }
}
