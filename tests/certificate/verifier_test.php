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
 * Unit tests for the EducheckoutSMS Platform certificate verifier.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Tests for the certificate verifier's lookup-and-enrich behaviour.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\certificate\verifier
 */
final class verifier_test extends \advanced_testcase {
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
     * A valid code resolves to the holder name, course, and issue date.
     *
     * @return void
     */
    public function test_describe_valid_certificate(): void {
        $user   = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Intro to Computing']);

        $cert = manager::issue($user->id, $course->id);

        $details = verifier::describe($cert->code);

        $this->assertNotNull($details);
        $this->assertSame($cert->id, $details->id);
        $this->assertStringContainsString('Ada', $details->holdername);
        $this->assertSame('Intro to Computing', $details->coursename);
        $this->assertGreaterThan(0, $details->timecreated);
    }

    /**
     * The reported holder and course are the issue-time snapshot, not live data.
     *
     * Renaming the user and course after issue must not change what the verifier
     * reports, so it always agrees with the immutable document already issued.
     *
     * @return void
     */
    public function test_describe_uses_issue_time_snapshot(): void {
        global $DB;

        $user   = $this->getDataGenerator()->create_user(['firstname' => 'Grace', 'lastname' => 'Hopper']);
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Compilers 101']);

        $cert = manager::issue($user->id, $course->id);

        // Rename the holder and course after the certificate has been issued.
        $DB->set_field('user', 'firstname', 'Renamed', ['id' => $user->id]);
        $DB->set_field('user', 'lastname', 'Person', ['id' => $user->id]);
        $DB->set_field('course', 'fullname', 'Different Course', ['id' => $course->id]);

        $details = verifier::describe($cert->code);

        $this->assertNotNull($details);
        $this->assertStringContainsString('Grace', $details->holdername);
        $this->assertStringNotContainsString('Renamed', $details->holdername);
        $this->assertSame('Compilers 101', $details->coursename);
    }

    /**
     * An unknown or empty code resolves to null.
     *
     * @return void
     */
    public function test_describe_unknown_or_empty_returns_null(): void {
        $this->assertNull(verifier::describe('NO-SUCH-CODE'));
        $this->assertNull(verifier::describe(''));
        $this->assertNull(verifier::describe('   '));
    }

    /**
     * A certificate whose expiry has passed is not verifiable.
     *
     * @return void
     */
    public function test_describe_expired_returns_null(): void {
        $user = $this->getDataGenerator()->create_user();
        $cert = manager::issue($user->id, null, null, time() - DAYSECS);

        $this->assertNull(verifier::describe($cert->code));
    }

    /**
     * A certificate with a future expiry is still verifiable.
     *
     * @return void
     */
    public function test_describe_future_expiry_is_valid(): void {
        $user = $this->getDataGenerator()->create_user();
        $cert = manager::issue($user->id, null, null, time() + DAYSECS);

        $details = verifier::describe($cert->code);

        $this->assertNotNull($details);
        $this->assertSame($cert->code, $details->code);
    }
}
