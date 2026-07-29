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
 * Unit tests for the EducheckoutSMS Platform term licence expiry task.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\licence_manager;

/**
 * Tests for the nightly expiry sweep of purchased term licences.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\task\expire_licences
 */
final class expire_licences_test extends \advanced_testcase {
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
     * Runs the sweep with output captured.
     *
     * @return void
     */
    private function run_task(): void {
        $task = new expire_licences();
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * A lapsed term licence is revoked; a future one is kept.
     *
     * @return void
     */
    public function test_lapsed_licence_revoked_future_kept(): void {
        licence_manager::license_pathway('vet', 'purchase-1', time() - MINSECS);
        licence_manager::license_pathway('he', 'purchase-2', time() + (30 * DAYSECS));

        $this->run_task();

        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
        $this->assertTrue(licence_manager::is_pathway_licensed('he'));
    }

    /**
     * A perpetual (manual) licence has no expiry and is never swept.
     *
     * @return void
     */
    public function test_perpetual_licence_kept(): void {
        licence_manager::license_pathway('membership');

        $this->run_task();

        $this->assertTrue(licence_manager::is_pathway_licensed('membership'));
    }

    /**
     * The kill-switch pauses expiry, leaving even a lapsed licence in place.
     *
     * @return void
     */
    public function test_killswitch_pauses_expiry(): void {
        set_config('enable_licence_expiry', '0', 'local_educheckoutsms_core');
        licence_manager::license_pathway('vet', 'purchase-1', time() - MINSECS);

        $this->run_task();

        $this->assertTrue(licence_manager::is_pathway_licensed('vet'));
    }

    /**
     * A licence entering the warning window notifies admins without revoking.
     *
     * @return void
     */
    public function test_warns_within_window(): void {
        $sink = $this->redirectMessages();
        $expiry = time() + (10 * DAYSECS);
        licence_manager::license_pathway('vet', 'purchase-1', $expiry);

        $this->run_task();

        $this->assertSame(1, $this->count_expiry_warnings($sink->get_messages()));
        // A warning does not revoke — the licence stays active.
        $this->assertTrue(licence_manager::is_pathway_licensed('vet'));
        // The warned flag records the expiry it covered.
        $this->assertSame($expiry, licence_manager::get_expiry_warned('vet'));
    }

    /**
     * A licence beyond the warning window is left alone.
     *
     * @return void
     */
    public function test_no_warning_outside_window(): void {
        $sink = $this->redirectMessages();
        licence_manager::license_pathway('vet', 'purchase-1', time() + (60 * DAYSECS));

        $this->run_task();

        $this->assertSame(0, $this->count_expiry_warnings($sink->get_messages()));
        $this->assertSame(0, licence_manager::get_expiry_warned('vet'));
    }

    /**
     * The warning is sent once per term, not on every nightly run.
     *
     * @return void
     */
    public function test_warning_sent_once_per_term(): void {
        $sink = $this->redirectMessages();
        licence_manager::license_pathway('vet', 'purchase-1', time() + (10 * DAYSECS));

        $this->run_task();
        $this->run_task();

        $this->assertSame(1, $this->count_expiry_warnings($sink->get_messages()));
    }

    /**
     * With email off, the warning is deferred (not silently consumed).
     *
     * @return void
     */
    public function test_warning_deferred_when_email_disabled(): void {
        set_config('email_enabled', '0', 'local_educheckoutsms_core');
        $sink = $this->redirectMessages();
        $expiry = time() + (10 * DAYSECS);
        licence_manager::license_pathway('vet', 'purchase-1', $expiry);

        $this->run_task();

        // Nothing was sent, and the warned flag is not set, so the single
        // reminder for this term is not spent.
        $this->assertSame(0, $this->count_expiry_warnings($sink->get_messages()));
        $this->assertSame(0, licence_manager::get_expiry_warned('vet'));

        // Re-enabling email lets a later sweep deliver the warning.
        set_config('email_enabled', '1', 'local_educheckoutsms_core');
        $this->run_task();
        $this->assertSame(1, $this->count_expiry_warnings($sink->get_messages()));
        $this->assertSame($expiry, licence_manager::get_expiry_warned('vet'));
    }

    /**
     * The kill-switch suppresses the warning as well as revocation.
     *
     * @return void
     */
    public function test_killswitch_suppresses_warning(): void {
        set_config('enable_licence_expiry', '0', 'local_educheckoutsms_core');
        $sink = $this->redirectMessages();
        licence_manager::license_pathway('vet', 'purchase-1', time() + (10 * DAYSECS));

        $this->run_task();

        $this->assertSame(0, $this->count_expiry_warnings($sink->get_messages()));
    }

    /**
     * Counts the licence-expiry warnings captured in a message sink.
     *
     * @param  array $messages The captured message objects.
     * @return int             The number of licence_expiry notifications.
     */
    private function count_expiry_warnings(array $messages): int {
        $count = 0;
        foreach ($messages as $message) {
            if ($message->eventtype === 'licence_expiry') {
                $count++;
            }
        }

        return $count;
    }
}
