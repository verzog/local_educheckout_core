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
 * Unit tests for the EducheckoutSMS Platform stale payment expiry task.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\payment\manager;

/**
 * Tests for the stale pending payment sweep.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\task\expire_stale_payments
 */
final class expire_stale_payments_test extends \advanced_testcase {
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
     * Old pending rows fail; recent and settled rows are untouched.
     *
     * @return void
     */
    public function test_only_stale_pending_payments_expire(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();

        $stale  = manager::record($user->id, 10.00);
        $recent = manager::record($user->id, 20.00);
        $paid   = manager::record($user->id, 30.00);
        manager::mark_paid($paid->id, 'pi_task_1');

        // Age two rows past the seven-day cutoff; the paid one must survive.
        $old = time() - (8 * DAYSECS);
        $DB->set_field(manager::TABLE, 'timecreated', $old, ['id' => $stale->id]);
        $DB->set_field(manager::TABLE, 'timecreated', $old, ['id' => $paid->id]);

        $task = new expire_stale_payments();
        ob_start();
        $task->execute();
        ob_end_clean();

        $this->assertSame(manager::STATUS_FAILED, manager::get($stale->id)->status);
        $this->assertSame(manager::STATUS_PENDING, manager::get($recent->id)->status);
        $this->assertSame(manager::STATUS_PAID, manager::get($paid->id)->status);
    }

    /**
     * A late settlement webhook can still recover an expired payment.
     *
     * @return void
     */
    public function test_expired_payment_recovers_on_late_settlement(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 40.00);
        $DB->set_field(manager::TABLE, 'timecreated', time() - (8 * DAYSECS), ['id' => $payment->id]);

        $task = new expire_stale_payments();
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame(manager::STATUS_FAILED, manager::get($payment->id)->status);

        // The failed-to-paid recovery transition is what makes the sweep safe.
        manager::mark_paid($payment->id, 'pi_late_1');
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);
    }
}
