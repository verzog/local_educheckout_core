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
 * Alerts guardians when a linked learner is marked absent.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\attendance\absence_notifier;

/**
 * Sends guardian absence alerts once a day.
 *
 * Each absence mark alerts a linked learner's guardians at most once, so a daily
 * run only messages when a new absence has been recorded. A no-op when
 * attendance, the guardian portal, or absence alerts are disabled.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class notify_attendance_absences extends \core\task\scheduled_task {
    /**
     * Returns the task name shown in the scheduled task admin screen.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_notify_attendance_absences', 'local_educheckoutsms_core');
    }

    /**
     * Alerts guardians of their learners' newly-recorded absences.
     *
     * @return void
     */
    public function execute(): void {
        absence_notifier::run();
    }
}
