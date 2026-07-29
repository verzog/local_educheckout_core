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
 * Scheduled task definitions for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

// Scheduled task definitions for local_educheckoutsms_core.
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
        'classname'  => 'local_educheckoutsms_core\task\count_enrolments',
        'blocking'   => 0,
        'minute'     => '0',
        'hour'       => '2',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Marks payments still pending after seven days as failed. Runs at 03:10
    // so it never contends with the 02:00 enrolment count; a late settlement
    // webhook can still recover a row via the failed-to-paid transition.
    [
        'classname'  => 'local_educheckoutsms_core\task\expire_stale_payments',
        'blocking'   => 0,
        'minute'     => '10',
        'hour'       => '3',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Revokes purchased term pathway licences once their expiry has passed.
    // Runs at 03:25, after the stale-payment sweep and clear of the 02:00
    // enrolment count; it only writes config and touches no network.
    [
        'classname'  => 'local_educheckoutsms_core\task\expire_licences',
        'blocking'   => 0,
        'minute'     => '25',
        'hour'       => '3',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Reconciles recent paid fee payments that were left unallocated (a rare
    // transient lock miss at settlement). Runs every 15 minutes so a student's
    // balance is corrected promptly; it is idempotent and a no-op when every
    // fee payment is already allocated.
    [
        'classname'  => 'local_educheckoutsms_core\task\allocate_fee_payments',
        'blocking'   => 0,
        'minute'     => '*/15',
        'hour'       => '*',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Raises late fees against overdue charges once a day. Runs at 03:40, after
    // the other 03:xx sweeps and clear of the 02:00 enrolment count; it is
    // idempotent (a charge is fined at most once per rule) and a no-op when no
    // fine rules exist or fees are disabled.
    [
        'classname'  => 'local_educheckoutsms_core\task\apply_late_fees',
        'blocking'   => 0,
        'minute'     => '40',
        'hour'       => '3',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Alerts guardians when a linked learner has overdue fees. Runs at 04:05,
    // after the 03:xx fee sweeps (so a same-day late fee is already reflected in
    // the balance) and clear of the 02:00 enrolment count. Idempotent — a
    // guardian is alerted once per overdue charge — and a no-op when fees, the
    // guardian portal, or guardian alerts are disabled.
    [
        'classname'  => 'local_educheckoutsms_core\task\notify_guardian_arrears',
        'blocking'   => 0,
        'minute'     => '5',
        'hour'       => '4',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Alerts guardians when a linked learner is marked absent. Runs at 04:20,
    // after the day's attendance is expected to have been marked and clear of
    // the other overnight sweeps. Idempotent — a guardian is alerted once per
    // absence mark — and a no-op when attendance, the guardian portal, or
    // absence alerts are disabled.
    [
        'classname'  => 'local_educheckoutsms_core\task\notify_attendance_absences',
        'blocking'   => 0,
        'minute'     => '20',
        'hour'       => '4',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],

    // Emails administrators the outcome-analytics digest once a week, at 06:30
    // on Monday — clear of the overnight sweeps (02:00-04:20) and timed for the
    // start of the working week. A no-op unless analytics and the digest opt-in
    // are both on, so a site never receives it until deliberately enabled.
    [
        'classname'  => 'local_educheckoutsms_core\task\send_analytics_digest',
        'blocking'   => 0,
        'minute'     => '30',
        'hour'       => '6',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '1',
        'disabled'   => 0,
    ],

    // Purges vault documents past their retention period. Runs at 04:35, after
    // the overnight sweeps (02:00-04:20) and clear of the enrolment count.
    // Throttled per run and a no-op unless document retention is enabled with a
    // positive period, so a site never auto-deletes documents until it opts in.
    [
        'classname'  => 'local_educheckoutsms_core\task\purge_expired_documents',
        'blocking'   => 0,
        'minute'     => '35',
        'hour'       => '4',
        'day'        => '*',
        'month'      => '*',
        'dayofweek'  => '*',
        'disabled'   => 0,
    ],
];
