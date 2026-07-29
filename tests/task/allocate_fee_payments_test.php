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
 * Unit tests for the EducheckoutSMS Platform fee-payment reconcile task.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Tests that the sweep allocates paid fee payments left unallocated.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\task\allocate_fee_payments
 */
final class allocate_fee_payments_test extends \advanced_testcase {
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
     * The task allocates a paid fee payment that was never allocated.
     *
     * @return void
     */
    public function test_reconciles_unallocated_fee_payment(): void {
        $user = $this->getDataGenerator()->create_user();
        $charge = charge_manager::assess($user->id, 100.00);
        // A settled fee payment recorded without allocation (as a lock miss leaves it).
        payment_manager::record(
            $user->id,
            100.00,
            null,
            null,
            payment_manager::STATUS_PAID,
            payment_manager::PURPOSE_FEE
        );
        $this->assertSame(charge_manager::STATUS_OUTSTANDING, charge_manager::get($charge->id)->status);

        (new allocate_fee_payments())->execute();

        $this->assertSame(charge_manager::STATUS_PAID, charge_manager::get($charge->id)->status);
        $this->assertEquals(0.0, charge_manager::balance($user->id));
    }

    /**
     * The task does nothing when the student has no outstanding charges.
     *
     * @return void
     */
    public function test_no_charges_leaves_payment_unallocated(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $payment = payment_manager::record(
            $user->id,
            100.00,
            null,
            null,
            payment_manager::STATUS_PAID,
            payment_manager::PURPOSE_FEE
        );

        (new allocate_fee_payments())->execute();

        $this->assertSame(0, $DB->count_records(charge_manager::ALLOCATION_TABLE, ['paymentid' => $payment->id]));
    }
}
