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
 * Unit tests for the EducheckoutSMS Platform guardian absence notifier.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\attendance;

use local_educheckoutsms_core\guardian\guardian_manager;
use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;

/**
 * Tests that guardian absence alerts fire once per absence mark and are gated.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\attendance\absence_notifier
 */
final class absence_notifier_test extends \advanced_testcase {
    /** A fixed base timestamp the session window is built from. */
    const BASE = 1600000000;

    /** @var \stdClass The learner being marked. */
    private $learner;

    /** @var \stdClass The guardian linked to the learner. */
    private $guardian;

    /** @var int The session to mark against. */
    private $sessionid;

    /**
     * Resets the database, enables the subsystems, and links a guardian.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('attendance_enabled', 1, 'local_educheckoutsms_core');
        set_config('guardians_enabled', 1, 'local_educheckoutsms_core');
        set_config('attendance_alerts_enabled', 1, 'local_educheckoutsms_core');

        $this->learner  = $this->getDataGenerator()->create_user();
        $this->guardian = $this->getDataGenerator()->create_user();
        guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);

        $room = resource_manager::save((object) ['type' => resource_manager::TYPE_ROOM, 'name' => 'A']);
        $this->sessionid = schedule_manager::book((object) [
            'resourceid' => $room,
            'title'      => 'Lesson',
            'starttime'  => self::BASE,
            'endtime'    => self::BASE + HOURSECS,
        ]);
    }

    /**
     * Marks the learner with the given status for the shared session.
     *
     * @param  string $status The attendance status to record.
     * @return int            The mark id.
     */
    private function mark(string $status): int {
        return attendance_manager::mark($this->sessionid, (int) $this->learner->id, $status);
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
     * An absence alerts the linked guardian exactly once, then never again.
     *
     * @return void
     */
    public function test_alerts_once_per_absence(): void {
        global $DB;

        $this->mark(attendance_manager::STATUS_ABSENT);

        $sink = $this->redirectMessages();
        $this->assertSame(1, absence_notifier::run());
        $this->assertSame(1, $this->count_alerts($sink->get_messages()));
        $this->assertEquals(
            1,
            $DB->count_records('local_educheckoutsms_core_absencealerts', [
                'guardianid' => $this->guardian->id,
                'learnerid'  => $this->learner->id,
            ])
        );

        // A second run must not re-alert the same mark.
        $sink2 = $this->redirectMessages();
        $this->assertSame(0, absence_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink2->get_messages()));
    }

    /**
     * Present, late, and excused marks never alert.
     *
     * @return void
     */
    public function test_non_absence_never_alerts(): void {
        foreach (
            [
                attendance_manager::STATUS_PRESENT,
                attendance_manager::STATUS_LATE,
                attendance_manager::STATUS_EXCUSED,
            ] as $status
        ) {
            $this->mark($status);
            $sink = $this->redirectMessages();
            $this->assertSame(0, absence_notifier::run());
            $this->assertSame(0, $this->count_alerts($sink->get_messages()));
        }
    }

    /**
     * A correction from absent to present before the run cancels the alert.
     *
     * @return void
     */
    public function test_corrected_absence_not_alerted(): void {
        $this->mark(attendance_manager::STATUS_ABSENT);
        $this->mark(attendance_manager::STATUS_PRESENT);

        $sink = $this->redirectMessages();
        $this->assertSame(0, absence_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));
    }

    /**
     * A learner whose only guardian link is pending is not alerted until consent.
     *
     * @return void
     */
    public function test_pending_consent_blocks_until_granted(): void {
        set_config('guardian_consent_required', 1, 'local_educheckoutsms_core');
        $learner = $this->getDataGenerator()->create_user();
        $guardian = $this->getDataGenerator()->create_user();
        $linkid = guardian_manager::link((int) $guardian->id, (int) $learner->id);
        attendance_manager::mark($this->sessionid, (int) $learner->id, attendance_manager::STATUS_ABSENT);

        $sink = $this->redirectMessages();
        $this->assertSame(0, absence_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));

        // Once consent is granted, the pending learner is alerted.
        guardian_manager::grant_consent($linkid, (int) $learner->id);
        $sink2 = $this->redirectMessages();
        $this->assertSame(1, absence_notifier::run());
        $this->assertSame(1, $this->count_alerts($sink2->get_messages()));
    }

    /**
     * Deleting a session removes the absence alerts about its marks.
     *
     * @return void
     */
    public function test_deleting_session_removes_alerts(): void {
        global $DB;

        $this->mark(attendance_manager::STATUS_ABSENT);
        $this->redirectMessages();
        absence_notifier::run();
        $this->assertEquals(1, $DB->count_records('local_educheckoutsms_core_absencealerts'));

        schedule_manager::delete($this->sessionid);
        $this->assertEquals(0, $DB->count_records('local_educheckoutsms_core_absencealerts'));
    }

    /**
     * With the absence-alert opt-in off, nothing is sent.
     *
     * @return void
     */
    public function test_disabled_is_noop(): void {
        set_config('attendance_alerts_enabled', 0, 'local_educheckoutsms_core');
        $this->mark(attendance_manager::STATUS_ABSENT);

        $sink = $this->redirectMessages();
        $this->assertSame(0, absence_notifier::run());
        $this->assertSame(0, $this->count_alerts($sink->get_messages()));
    }
}
