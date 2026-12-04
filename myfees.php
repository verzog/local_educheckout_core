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
 * A learner's own fee account for the EducheckoutSMS Platform.
 *
 * Lists the logged-in student's outstanding charges and their balance, and —
 * when online payment is available — offers a Pay button that starts a hosted
 * checkout. Settlement is recorded by the webhook handler and applied to the
 * charges by the allocator, never by this page.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
// The conditional include is not recognised by moodle.Files.MoodleInternal,
// which only accepts an unconditional config.php require as the first statement;
// it is suppressed around the block below since config.php is in fact included
// before any other change in global state.
// phpcs:disable moodle.Files.MoodleInternal
if (file_exists(__DIR__ . '/../../config.php')) {
    require(__DIR__ . '/../../config.php');
} else {
    require(__DIR__ . '/../../../config.php');
}
// phpcs:enable moodle.Files.MoodleInternal

use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\payment\fee_checkout;
use core\output\notification;

require_login();

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/myfees.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('myfees_heading', $component));
$PAGE->set_heading(get_string('myfees_heading', $component));

$userid = (int) $USER->id;

// Pay action: start a hosted checkout for the whole outstanding balance and
// redirect to it. A gateway or state error redirects back with a notice.
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'pay' && confirm_sesskey()) {
    try {
        $checkouturl = fee_checkout::start($userid);
        redirect($checkouturl);
    } catch (\moodle_exception $e) {
        redirect($pageurl, $e->getMessage(), null, notification::NOTIFY_ERROR);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('myfees_heading', $component));
echo html_writer::tag('p', get_string('myfees_intro', $component));

$charges = charge_manager::get_outstanding_for_user($userid);

if (!$charges) {
    echo $OUTPUT->notification(get_string('myfees_none', $component), 'info');
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/educheckoutsms_core/myinvoices.php'),
            get_string('myfees_invoices_link', $component)
        ),
        'mb-3'
    );
    echo $OUTPUT->footer();
    exit;
}

$dateformat = get_string('strftimedate', 'langconfig');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('charge_col_description', $component),
    get_string('charge_col_amount', $component),
    get_string('charge_col_outstanding', $component),
    get_string('charge_col_duedate', $component),
];

foreach ($charges as $charge) {
    $table->data[] = [
        s((string) ($charge->description ?? '')),
        format_float((float) $charge->amount, 2),
        format_float(charge_manager::outstanding_amount($charge), 2),
        $charge->duedate ? userdate($charge->duedate, $dateformat) : '—',
    ];
}

echo html_writer::table($table);

$balance = charge_manager::balance($userid);
echo html_writer::tag(
    'p',
    get_string('myfees_balance', $component, format_float($balance, 2)),
    ['class' => 'lead']
);

// Offer the Pay button only when a click would actually reach the gateway;
// otherwise explain that online payment is not available right now.
if (fee_checkout::is_available($userid)) {
    echo $OUTPUT->single_button(
        new moodle_url($pageurl, ['action' => 'pay']),
        get_string('myfees_pay', $component, format_float($balance, 2)),
        'post'
    );
} else {
    echo $OUTPUT->notification(get_string('myfees_pay_unavailable', $component), 'info');
}

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/educheckoutsms_core/fee_statement.php'),
        get_string('myfees_statement_link', $component)
    ),
    'mt-3'
);
echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/educheckoutsms_core/myinvoices.php'),
        get_string('myfees_invoices_link', $component)
    ),
    'mb-3'
);

echo $OUTPUT->footer();
