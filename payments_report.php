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
 * Payments report and refund action for the EducheckoutSMS Platform.
 *
 * Lists recent ledger payments for administrators. Certificate managers with
 * the managepayments capability can request a full refund of a settled
 * payment; the ledger row flips to refunded only when Stripe confirms via the
 * charge.refunded webhook, never from this page.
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
require_once($CFG->libdir . '/adminlib.php');

use local_educheckoutsms_core\payment\manager;
use local_educheckoutsms_core\payment\refund_service;
use local_educheckoutsms_core\invoice\manager as invoice_manager;

admin_externalpage_setup('local_educheckoutsms_core_payments_report');

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/payments_report.php');

$canrefund = has_capability('local/educheckoutsms_core:managepayments', $context);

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

// Manual invoice generation: a manager can generate the tax invoice for a
// settled payment that has none yet. Non-destructive and idempotent, so it is
// sesskey-guarded but needs no confirmation step. Honours the kill-switch.
$generateinvoice = optional_param('generateinvoice', 0, PARAM_INT);
if ($generateinvoice && $canrefund && invoice_manager::is_enabled() && confirm_sesskey()) {
    $payment = manager::get($generateinvoice);
    if ($payment && $payment->status === manager::STATUS_PAID) {
        $invoice = invoice_manager::generate_for_payment($generateinvoice);
        if ($invoice) {
            redirect(
                $pageurl,
                get_string('invoice_generated', $component),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
        // Generation produced nothing (numbering lock lost, a render failure, or
        // the seller identity is not configured): report it, never a false
        // success that implies a document exists when none does.
        redirect(
            $pageurl,
            get_string('invoice_generate_failed', $component),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    redirect($pageurl);
}

// The report: most recent payments with the holder's name resolved properly.
$namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
$sql = "SELECT p.*{$namefields}
          FROM {local_educheckoutsms_core_payments} p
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

// Pre-fetch the invoices for the listed payments in one query, so the per-row
// action column can show a download or generate control without a query each.
$invoicesbypayment = [];
$invoicerecords = $DB->get_records_list(invoice_manager::TABLE, 'paymentid', array_keys($payments));
foreach ($invoicerecords as $invoicerecord) {
    $invoicesbypayment[(int) $invoicerecord->paymentid] = $invoicerecord;
}
// Only offer manual generation when it will actually succeed: invoicing on and
// the seller identity configured.
$invoicingon = invoice_manager::is_enabled() && invoice_manager::is_configured();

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

    $actions = [];
    if (
        $canrefund
        && $payment->status === manager::STATUS_PAID
        && !empty($payment->stripe_payment_id)
        && manager::is_enabled()
    ) {
        $actions[] = $OUTPUT->single_button(
            new moodle_url($pageurl, ['refund' => $payment->id]),
            get_string('refund_button', $component),
            'get'
        );
    }

    // Invoice control: a download link once an invoice exists, otherwise a
    // generate button for a settled payment while invoicing is enabled.
    if ($canrefund) {
        $invoice = $invoicesbypayment[(int) $payment->id] ?? null;
        if ($invoice) {
            $fileurl = moodle_url::make_pluginfile_url(
                $context->id,
                $component,
                invoice_manager::FILEAREA,
                $invoice->id,
                '/',
                invoice_manager::filename($invoice->invoicenumber),
                true
            );
            $actions[] = html_writer::link($fileurl, get_string('invoice_download', $component));
        } else if ($invoicingon && $payment->status === manager::STATUS_PAID) {
            $actions[] = $OUTPUT->single_button(
                new moodle_url($pageurl, ['generateinvoice' => $payment->id, 'sesskey' => sesskey()]),
                get_string('invoice_generate', $component),
                'post'
            );
        }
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
        implode(' ', $actions),
    ];
}

echo html_writer::table($table);
echo html_writer::tag('p', get_string('report_recent_note', $component));
echo $OUTPUT->footer();
