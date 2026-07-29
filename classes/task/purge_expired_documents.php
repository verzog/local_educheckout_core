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
 * Purges vault documents whose retention period has lapsed.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\welfare\document_manager;

/**
 * Deletes inbound vault documents older than the configured retention period.
 *
 * A no-op unless retention is enabled and a positive retention period is set,
 * so a site never auto-deletes documents until it deliberately opts in. Runs
 * independently of the vault UI kill-switch: old documents are still purged for
 * compliance even after the vault surface is turned off. Throttled per run
 * (CLAUDE.md §8) so a large backlog cannot starve cron.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class purge_expired_documents extends \core\task\scheduled_task {
    /**
     * Returns the task name shown in the scheduled task admin screen.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_purge_expired_documents', 'local_educheckoutsms_core');
    }

    /**
     * Purges documents past their retention period, if retention is enabled.
     *
     * @return void
     */
    public function execute(): void {
        if ((string) get_config('local_educheckoutsms_core', 'document_retention_enabled') !== '1') {
            return;
        }

        $months = (int) get_config('local_educheckoutsms_core', 'document_retention_months');
        if ($months <= 0) {
            return;
        }

        document_manager::purge_expired($months);
    }
}
