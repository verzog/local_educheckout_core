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
 * Raises late fees against overdue charges.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\fee\adjustment_manager;
use local_educheckoutsms_core\fee\charge_manager;

/**
 * Applies fine rules to overdue charges once a day.
 *
 * For each outstanding charge past its due date, any matching fine rule that has
 * not already fined it raises a late-fee charge. Application is idempotent (a
 * charge is fined at most once per rule) and capped per run so a large backlog
 * cannot starve cron. Gated by the fees kill-switch, so disabling fees stops all
 * late-fee accrual without a code change.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class apply_late_fees extends \core\task\scheduled_task {
    /** Maximum overdue charges to process per run, so a backlog cannot starve cron. */
    const BATCH = 200;

    /**
     * Returns the task name shown in the scheduled task admin screen.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_apply_late_fees', 'local_educheckoutsms_core');
    }

    /**
     * Fines a capped batch of overdue charges per their matching fine rules.
     *
     * @return void
     */
    public function execute(): void {
        if (!charge_manager::is_enabled()) {
            return;
        }

        foreach (adjustment_manager::get_overdue_charges(self::BATCH) as $charge) {
            adjustment_manager::apply_late_fee($charge);
        }
    }
}
