<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Scheduled task definitions for the EduCheckout Platform core plugin.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

// Scheduled task definitions for local_educheckout_core.
//
// count_enrolments runs nightly at 02:00 Australia/Sydney time.
// It aggregates active enrolment counts from all installed pathways,
// writes the total and current tier to config_plugins, and manages
// the 30-day soft grace period when tier limits are exceeded.
//
// Choosing 02:00 avoids overlap with Moodle's own nightly tasks
// (grade aggregation, message queue) which typically run at 00:00.

$tasks = [
    [
        'classname'  => 'local_educheckout_core\task\count_enrolments',
        'blocking'   => 0,
        'minute'     => '0',
        'hour'       => '2',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],
];
