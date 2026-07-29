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
 * Unit tests for the EducheckoutSMS Platform outcome-analytics digest.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\analytics;

use local_educheckoutsms_core\attendance\attendance_manager;
use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;

/**
 * Tests the digest's gating, composed body, and admin delivery.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\analytics\digest
 */
final class digest_test extends \advanced_testcase {
    /**
     * Resets the database and enables the source subsystems.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('attendance_enabled', 1, 'local_educheckoutsms_core');
        set_config('fees_enabled', 1, 'local_educheckoutsms_core');
    }

    /**
     * The digest runs only when both analytics and its own opt-in are on.
     *
     * @return void
     */
    public function test_is_enabled_requires_both_switches(): void {
        // Both off (defaults).
        $this->assertFalse(digest::is_enabled());

        // Analytics on, digest opt-in still off.
        set_config('analytics_enabled', 1, 'local_educheckoutsms_core');
        $this->assertFalse(digest::is_enabled());

        // Digest opt-in on but analytics off.
        set_config('analytics_enabled', 0, 'local_educheckoutsms_core');
        set_config('analytics_digest_enabled', 1, 'local_educheckoutsms_core');
        $this->assertFalse(digest::is_enabled());

        // Both on.
        set_config('analytics_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(digest::is_enabled());
    }

    /**
     * The body reports the current headline metrics and links the dashboard.
     *
     * @return void
     */
    public function test_body_reports_metrics(): void {
        // One present and one absent mark gives a 50% attendance rate.
        $room = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $base = 1600000000;
        $sessionid = schedule_manager::book((object) [
            'resourceid' => $room,
            'title'      => 'Lesson',
            'starttime'  => $base,
            'endtime'    => $base + HOURSECS,
        ]);
        $present = $this->getDataGenerator()->create_user();
        $absent = $this->getDataGenerator()->create_user();
        attendance_manager::mark($sessionid, (int) $present->id, attendance_manager::STATUS_PRESENT);
        attendance_manager::mark($sessionid, (int) $absent->id, attendance_manager::STATUS_ABSENT);

        // One learner owing 40.00.
        $debtor = $this->getDataGenerator()->create_user();
        charge_manager::assess((int) $debtor->id, 40.0, 'Course fee');

        $body = digest::body();

        $this->assertStringContainsString('50%', $body);
        $this->assertStringContainsString('40.00', $body);
        $this->assertStringContainsString('/local/educheckoutsms_core/analytics.php', $body);
    }

    /**
     * The digest carries aggregates only — no learner-level personal data.
     *
     * Guards the privacy stance recorded in the provider: the digest names no
     * individual learner, so a learner with a distinctive name who has an
     * attendance mark and an outstanding charge must not appear in the body.
     *
     * @return void
     */
    public function test_body_contains_no_learner_pii(): void {
        $learner = $this->getDataGenerator()->create_user([
            'firstname' => 'Distinctivefirst',
            'lastname'  => 'Distinctivelast',
        ]);

        $room = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $base = 1600000000;
        $sessionid = schedule_manager::book((object) [
            'resourceid' => $room,
            'title'      => 'Lesson',
            'starttime'  => $base,
            'endtime'    => $base + HOURSECS,
        ]);
        attendance_manager::mark($sessionid, (int) $learner->id, attendance_manager::STATUS_ABSENT);
        charge_manager::assess((int) $learner->id, 25.0, 'Course fee');

        $body = digest::body();

        $this->assertStringNotContainsString('Distinctivefirst', $body);
        $this->assertStringNotContainsString('Distinctivelast', $body);
    }

    /**
     * With nothing marked, the body notes the absence rather than a bare dash.
     *
     * @return void
     */
    public function test_body_notes_when_no_attendance(): void {
        $body = digest::body();

        $this->assertStringContainsString(
            get_string('analytics_digest_rate_none', 'local_educheckoutsms_core'),
            $body
        );
    }

    /**
     * When enabled, the digest reaches the administrator.
     *
     * @return void
     */
    public function test_run_notifies_admin(): void {
        set_config('analytics_enabled', 1, 'local_educheckoutsms_core');
        set_config('analytics_digest_enabled', 1, 'local_educheckoutsms_core');

        $sink = $this->redirectMessages();
        $sent = digest::run();

        $this->assertSame(1, $sent);
        $this->assertSame(1, $this->count_digests($sink->get_messages()));
    }

    /**
     * With the opt-in off, the digest sends nothing even if analytics is on.
     *
     * @return void
     */
    public function test_run_noop_when_optin_off(): void {
        set_config('analytics_enabled', 1, 'local_educheckoutsms_core');

        $sink = $this->redirectMessages();
        $sent = digest::run();

        $this->assertSame(0, $sent);
        $this->assertSame(0, $this->count_digests($sink->get_messages()));
    }

    /**
     * The communication kill-switch suppresses the digest entirely.
     *
     * @return void
     */
    public function test_run_respects_email_killswitch(): void {
        set_config('analytics_enabled', 1, 'local_educheckoutsms_core');
        set_config('analytics_digest_enabled', 1, 'local_educheckoutsms_core');
        set_config('email_enabled', '0', 'local_educheckoutsms_core');

        $sink = $this->redirectMessages();
        $sent = digest::run();

        $this->assertSame(0, $sent);
        $this->assertSame(0, $this->count_digests($sink->get_messages()));
    }

    /**
     * Counts the analytics-digest notifications captured in a message sink.
     *
     * @param  array $messages The captured message objects.
     * @return int             The number of analytics_digest notifications.
     */
    private function count_digests(array $messages): int {
        $count = 0;
        foreach ($messages as $message) {
            if ($message->eventtype === 'analytics_digest') {
                $count++;
            }
        }

        return $count;
    }
}
