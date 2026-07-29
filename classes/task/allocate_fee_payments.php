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
 * Reconciles paid fee payments that were left unallocated.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\fee\allocator;
use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Retries allocation for recent paid fee payments that have no allocation yet.
 *
 * Allocation normally happens the moment a fee payment settles, but a transient
 * lock miss (two settlements for the same student overlapping) can leave one
 * paid but unallocated. This sweep re-runs the allocator — which is idempotent
 * and locked — for recent unallocated fee payments, so no paid money is left
 * un-applied to a student's charges. A window bounds it so long-standing credits
 * (a payment made when nothing was owed) are not re-checked forever.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class allocate_fee_payments extends \core\task\scheduled_task {
    /** Maximum payments to reconcile per run, so a backlog cannot starve cron. */
    const BATCH = 100;

    /** Only reconcile fee payments settled within this many days. */
    const WINDOW_DAYS = 7;

    /**
     * Returns the task name shown in the scheduled task admin screen.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_allocate_fee_payments', 'local_educheckoutsms_core');
    }

    /**
     * Reconciles a capped batch of recent unallocated paid fee payments.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $sql = "SELECT p.id
                  FROM {local_educheckoutsms_core_payments} p
                 WHERE p.purpose = :purpose
                   AND p.status = :status
                   AND p.timecreated >= :since
                   AND NOT EXISTS (
                           SELECT 1
                             FROM {local_educheckoutsms_core_allocations} a
                            WHERE a.paymentid = p.id)
              ORDER BY p.timecreated ASC";

        $records = $DB->get_records_sql($sql, [
            'purpose' => payment_manager::PURPOSE_FEE,
            'status'  => payment_manager::STATUS_PAID,
            'since'   => time() - (self::WINDOW_DAYS * DAYSECS),
        ], 0, self::BATCH);

        foreach ($records as $record) {
            allocator::allocate_payment((int) $record->id);
        }
    }
}
