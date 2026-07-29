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
 * Unit tests for the EducheckoutSMS Platform guardian arrears notifier.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\guardian;

use local_educheckoutsms_core\fee\charge_manager;

/**
 * Tests that guardian arrears alerts fire once per overdue charge and are gated.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\guardian\arrears_notifier
 */
final class arrears_notifier_test extends \advanced_testcase {
    /** @var \stdClass The learner who owes the fees. */
    private $learner;

    /** @var \stdClass The guardian linked to the learner. */
    private $guardian;

    /**
     * Resets the database and creates a linked guardian and learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('fees_enabled', 1, 'local_educheckoutsms_core');
        set_config('guardians_enabled', 1, 'local_educheckoutsms_core');
        set_config('guardian_arrears_enabled', 1, 'local_educheckoutsms_core');

        $this->learner  = $this->getDataGenerator()->create_user();
        $this->guardian = $this->getDataGenerator()->create_user();
        guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);
    }

    /**
     * Raises an overdue charge against the learner.
     *
     * @param  float $amount The charge amount.
     * @return \stdClass      The created charge record.
     */
    private function overdue_charge(float $amount = 50.0): \stdClass {
        return charge_manager::assess($this->learner->id, $amount, 'Course fee', [
            'duedate' => time() - DAYSECS,
        ]);
    }

    /**
     * Counts the guardian_alert messages captured by a sink.
     *
     * @param  array $messages The messages from the sink.
     * @return int             The number of guardian alerts.
     */
    private function count_alerts(array $messages): int {
        $count = 0;
        foreach ($messages as $message) {
            if ($message->eventtype === 'guardian_alert') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * An overdue charge alerts the linked guardian exactly once, then never again.
     *
     * @return void
     */
    public function test_alerts_once_per_charge(): void {
        global $DB;

        $this->overdue_charge();

        $sink = $this->redirectMessages();
        $this->assertSame(1, arrears_notifier::run());
        $this->assertSame(1, $this->count_alerts($sink->get_messages()));
        $this->assertEquals(
            1,
            $DB->count_records('local_educheckoutsms_core_guardianalerts', [
                'guardianid' => $this->guardian->id,
                'learnerid'  => $this->learner->id,
            ])
        );

        // A second run must not re-alert the same charge.
        $sink2 = $this->redirectMessages();
        $this->assertSame(0, arrears_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink2->get_messages()));
    }

    /**
     * A newly overdue charge re-alerts even after an earlier charge was logged.
     *
     * @return void
     */
    public function test_new_charge_alerts_again(): void {
        $this->overdue_charge();
        arrears_notifier::run();

        // A second overdue charge appears later.
        $this->overdue_charge(20.0);

        $sink = $this->redirectMessages();
        $this->assertSame(1, arrears_notifier::run());
        $this->assertSame(1, $this->count_alerts($sink->get_messages()));
    }

    /**
     * A learner whose only guardian link is pending is never alerted, and does
     * not occupy the batch window, until the learner grants consent.
     *
     * @return void
     */
    public function test_pending_guardian_not_alerted(): void {
        set_config('guardian_consent_required', 1, 'local_educheckoutsms_core');
        $learner  = $this->getDataGenerator()->create_user();
        $guardian = $this->getDataGenerator()->create_user();
        $linkid = guardian_manager::link((int) $guardian->id, (int) $learner->id);
        charge_manager::assess($learner->id, 40.0, 'Course fee', ['duedate' => time() - DAYSECS]);

        // The pending guardian is not a candidate, so nothing is sent.
        $sink = $this->redirectMessages();
        $this->assertSame(0, arrears_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));

        // Once the learner grants consent, the guardian is alerted.
        guardian_manager::grant_consent($linkid, (int) $learner->id);
        $sink2 = $this->redirectMessages();
        $this->assertSame(1, arrears_notifier::run());
        $this->assertSame(1, $this->count_alerts($sink2->get_messages()));
    }

    /**
     * With the guardian fee-arrears switch off, no arrears alert is sent.
     *
     * @return void
     */
    public function test_disabled_sends_nothing(): void {
        set_config('guardian_arrears_enabled', 0, 'local_educheckoutsms_core');
        $this->overdue_charge();

        $sink = $this->redirectMessages();
        $this->assertSame(0, arrears_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));
    }

    /**
     * A charge that is not yet due does not alert.
     *
     * @return void
     */
    public function test_future_due_charge_does_not_alert(): void {
        charge_manager::assess($this->learner->id, 40.0, 'Future fee', [
            'duedate' => time() + DAYSECS,
        ]);

        $sink = $this->redirectMessages();
        $this->assertSame(0, arrears_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));
    }

    /**
     * A learner with no linked guardian produces no alert.
     *
     * @return void
     */
    public function test_no_guardian_no_alert(): void {
        $loner = $this->getDataGenerator()->create_user();
        charge_manager::assess($loner->id, 30.0, 'Course fee', ['duedate' => time() - DAYSECS]);

        $sink = $this->redirectMessages();
        // The linked learner has no overdue charge; the loner has no guardian.
        $this->assertSame(0, arrears_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));
    }
}
