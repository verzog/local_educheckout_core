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
 * Stale pending payment expiry task for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\payment\manager;

/**
 * Marks long-pending payments as failed so the ledger reflects reality.
 *
 * A Stripe Checkout session lives at most 24 hours, and async payment methods
 * settle within a few business days of completion, so a payment still pending
 * after a week can no longer succeed silently. This network-free sweep keeps
 * abandoned checkouts from lingering as pending forever. It is safe against a
 * genuinely late settlement webhook, because the ledger's state machine allows
 * the failed-to-paid recovery transition.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class expire_stale_payments extends \core\task\scheduled_task {
    /**
     * Returns the task name shown in the admin task list.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_expire_stale_payments', 'local_educheckoutsms_core');
    }

    /**
     * Marks pending payments older than seven days as failed.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        // A duration cutoff, not a calendar boundary, so plain seconds maths
        // is safe here (CLAUDE.md 5.6 concerns day-boundary arithmetic).
        $cutoff = time() - (7 * DAYSECS);

        $stale = $DB->get_records_select(
            manager::TABLE,
            'status = :status AND timecreated < :cutoff',
            ['status' => manager::STATUS_PENDING, 'cutoff' => $cutoff],
            '',
            'id'
        );

        foreach ($stale as $payment) {
            manager::mark_failed((int) $payment->id);
        }

        mtrace('local_educheckoutsms_core: expired ' . count($stale) . ' stale pending payment(s).');
    }
}
