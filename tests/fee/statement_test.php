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
 * Unit tests for the EducheckoutSMS Platform fee account statement.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Tests statement aggregation and PDF rendering.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\fee\statement
 */
final class statement_test extends \advanced_testcase {
    /**
     * Resets the database and sets an admin actor before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Builds a student with a representative mix of charges.
     *
     * One paid, one outstanding, one waived, one cancelled.
     *
     * @return int The student id.
     */
    private function student_with_account(): int {
        $user = $this->getDataGenerator()->create_user();

        $paid = charge_manager::assess($user->id, 100.00, 'Tuition');
        $payment = payment_manager::record(
            $user->id,
            100.00,
            null,
            null,
            payment_manager::STATUS_PAID,
            payment_manager::PURPOSE_FEE
        );
        allocator::allocate_to_charge($payment->id, (int) $paid->id, 100.00);

        charge_manager::assess($user->id, 50.00, 'Materials');

        $waived = charge_manager::assess($user->id, 30.00, 'Late fee');
        charge_manager::waive((int) $waived->id);

        $cancelled = charge_manager::assess($user->id, 20.00, 'Error');
        charge_manager::cancel((int) $cancelled->id);

        return (int) $user->id;
    }

    /**
     * summary_for_user totals charged, paid, waived, and the live balance.
     *
     * @return void
     */
    public function test_summary_totals(): void {
        $userid = $this->student_with_account();

        $summary = statement::summary_for_user($userid);

        // Charged excludes the cancelled charge: 100 + 50 + 30.
        $this->assertEqualsWithDelta(180.00, $summary->charged, 0.001);
        $this->assertEqualsWithDelta(100.00, $summary->paid, 0.001);
        $this->assertEqualsWithDelta(30.00, $summary->waived, 0.001);
        // Only the outstanding charge remains owing.
        $this->assertEqualsWithDelta(50.00, $summary->balance, 0.001);
    }

    /**
     * rows_for_user lists every charge oldest first with its paid/outstanding.
     *
     * @return void
     */
    public function test_rows_reflect_each_charge(): void {
        $userid = $this->student_with_account();

        $rows = statement::rows_for_user($userid);

        $this->assertCount(4, $rows);
        // Oldest first: the paid tuition charge leads.
        $this->assertSame('Tuition', $rows[0]->description);
        $this->assertEqualsWithDelta(100.00, $rows[0]->paid, 0.001);
        $this->assertEqualsWithDelta(0.0, $rows[0]->outstanding, 0.001);
        // The outstanding materials charge still owes its full amount.
        $this->assertSame('Materials', $rows[1]->description);
        $this->assertEqualsWithDelta(0.0, $rows[1]->paid, 0.001);
        $this->assertEqualsWithDelta(50.00, $rows[1]->outstanding, 0.001);
    }

    /**
     * render_for_user returns a non-empty PDF document.
     *
     * @return void
     */
    public function test_render_produces_pdf(): void {
        $userid = $this->student_with_account();

        $pdf = statement::render_for_user($userid);

        $this->assertNotEmpty($pdf);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * An account with no charges renders an empty-statement PDF cleanly.
     *
     * @return void
     */
    public function test_empty_account(): void {
        $userid = (int) $this->getDataGenerator()->create_user()->id;

        $summary = statement::summary_for_user($userid);
        $this->assertEqualsWithDelta(0.0, $summary->charged, 0.001);
        $this->assertEqualsWithDelta(0.0, $summary->balance, 0.001);
        $this->assertEmpty(statement::rows_for_user($userid));

        $pdf = statement::render_for_user($userid);
        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
