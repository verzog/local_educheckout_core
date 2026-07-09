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
 * Payments report and refund action for the EduCheckout Platform.
 *
 * Lists recent ledger payments for administrators. Certificate managers with
 * the managepayments capability can request a full refund of a settled
 * payment; the ledger row flips to refunded only when Stripe confirms via the
 * charge.refunded webhook, never from this page.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
// The conditional include is not recognised by moodle.Files.MoodleInternal,
// which only accepts an unconditional config.php require as the first statement;
// it is ignored on the line below since config.php is in fact included before
// any other change in global state.
if (file_exists(__DIR__ . '/../../config.php')) { // phpcs:ignore moodle.Files.MoodleInternal
    require(__DIR__ . '/../../config.php');
} else {
    require(__DIR__ . '/../../../config.php');
}
require_once($CFG->libdir . '/adminlib.php');

use local_educheckout_core\payment\manager;
use local_educheckout_core\payment\refund_service;

admin_externalpage_setup('local_educheckout_core_payments_report');

$component = 'local_educheckout_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckout_core/payments_report.php');

$canrefund = has_capability('local/educheckout_core:managepayments', $context);

// Refund action: confirmation first, then a sesskey-checked request.
$refundid = optional_param('refund', 0, PARAM_INT);
$confirm  = optional_param('confirm', 0, PARAM_BOOL);
if ($refundid && $canrefund) {
    $payment = manager::get($refundid);
    if (!$payment) {
        redirect($pageurl);
    }

    if ($confirm && confirm_sesskey()) {
        refund_service::request($refundid);
        redirect(
            $pageurl,
            get_string('refund_requested', $component),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    // Confirmation guard before the destructive action (CLAUDE.md §8).
    $user = \core_user::get_user($payment->userid);
    $details = (object) [
        'id'       => $payment->id,
        'amount'   => format_float((float) $payment->amount, 2),
        'currency' => s($payment->currency),
        'user'     => $user ? s(fullname($user)) : get_string('unknownuser'),
    ];
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('refund_confirm', $component, $details),
        new moodle_url($pageurl, ['refund' => $refundid, 'confirm' => 1, 'sesskey' => sesskey()]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

// The report: most recent payments with the holder's name resolved properly.
$namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
$sql = "SELECT p.*{$namefields}
          FROM {local_educheckout_core_payments} p
          JOIN {user} u ON u.id = p.userid
      ORDER BY p.timecreated DESC";
$payments = $DB->get_records_sql($sql, [], 0, 100);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('payments_report', $component));

if (!$payments) {
    echo $OUTPUT->notification(get_string('report_no_payments', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('report_col_id', $component),
    get_string('report_col_user', $component),
    get_string('report_col_amount', $component),
    get_string('report_col_gst', $component),
    get_string('report_col_currency', $component),
    get_string('report_col_status', $component),
    get_string('report_col_pathway', $component),
    get_string('report_col_date', $component),
    get_string('report_col_actions', $component),
];

$dateformat = get_string('strftimedatetimeshort', 'langconfig');

foreach ($payments as $payment) {
    $statuskey = 'payment_status_' . $payment->status;
    $status = get_string_manager()->string_exists($statuskey, $component)
        ? get_string($statuskey, $component)
        : s($payment->status);

    $action = '';
    if (
        $canrefund
        && $payment->status === manager::STATUS_PAID
        && !empty($payment->stripe_payment_id)
        && manager::is_enabled()
    ) {
        $action = $OUTPUT->single_button(
            new moodle_url($pageurl, ['refund' => $payment->id]),
            get_string('refund_button', $component),
            'get'
        );
    }

    $table->data[] = [
        (int) $payment->id,
        s(fullname($payment)),
        format_float((float) $payment->amount, 2),
        format_float((float) $payment->gst, 2),
        s($payment->currency),
        $status,
        s((string) ($payment->pathway ?? '')),
        userdate($payment->timecreated, $dateformat),
        $action,
    ];
}

echo html_writer::table($table);
echo html_writer::tag('p', get_string('report_recent_note', $component));
echo $OUTPUT->footer();
