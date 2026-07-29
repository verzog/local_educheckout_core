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
 * Sends the periodic outcome-analytics digest to administrators.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\analytics\digest;

/**
 * Emails administrators the outcome-analytics snapshot on a schedule.
 *
 * A no-op unless analytics and the digest opt-in are both enabled, so a site
 * never receives the digest until it deliberately turns it on.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class send_analytics_digest extends \core\task\scheduled_task {
    /**
     * Returns the task name shown in the scheduled task admin screen.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_send_analytics_digest', 'local_educheckoutsms_core');
    }

    /**
     * Sends the outcome-analytics digest to administrators.
     *
     * @return void
     */
    public function execute(): void {
        digest::run();
    }
}
