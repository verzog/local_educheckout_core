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
 * Tax invoices report for the EducheckoutSMS Platform.
 *
 * Lists recent generated invoices for administrators, with a download link and,
 * for holders of the managepayments capability, a manual email-to-buyer action.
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

use local_educheckoutsms_core\invoice\manager;
use local_educheckoutsms_core\messenger;

admin_externalpage_setup('local_educheckoutsms_core_invoices_report');

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/invoices_report.php');

$canmanage = has_capability('local/educheckoutsms_core:managepayments', $context);

// Manual email action: a manager can email an invoice to its buyer. Guarded by
// the capability, the email kill-switch, and sesskey; handled before output.
$emailid = optional_param('emailinvoice', 0, PARAM_INT);
if ($emailid && $canmanage && messenger::is_enabled() && confirm_sesskey()) {
    $invoice = manager::get($emailid);
    $sent = $invoice ? messenger::email_invoice($emailid) : false;

    if ($sent) {
        redirect(
            $pageurl,
            get_string('email_invoice_sent', $component, s((string) $invoice->buyername)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    redirect(
        $pageurl,
        get_string('email_invoice_failed', $component),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

$invoices = manager::get_recent(100);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('invoices_report', $component));

if (!$invoices) {
    echo $OUTPUT->notification(get_string('invoices_report_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('invoice_col_number', $component),
    get_string('invoice_col_buyer', $component),
    get_string('report_col_amount', $component),
    get_string('report_col_gst', $component),
    get_string('report_col_currency', $component),
    get_string('report_col_date', $component),
    get_string('report_col_actions', $component),
];

$dateformat = get_string('strftimedatetimeshort', 'langconfig');
$emailenabled = messenger::is_enabled();

foreach ($invoices as $invoice) {
    // The invoice pluginfile callback serves a PDF only to the buyer or a
    // managepayments holder, so only a manager gets actions here; a delegated
    // viewreports-only role would otherwise see a download link the file
    // callback denies. This mirrors payments_report.php.
    $actions = '';
    if ($canmanage) {
        $fileurl = moodle_url::make_pluginfile_url(
            $context->id,
            $component,
            manager::FILEAREA,
            $invoice->id,
            '/',
            manager::filename($invoice->invoicenumber),
            true
        );
        $actions = html_writer::link($fileurl, get_string('invoice_download', $component));

        // A manager can email the invoice to its buyer when platform email is on.
        if ($emailenabled) {
            $actions .= ' ' . $OUTPUT->single_button(
                new moodle_url($pageurl, ['emailinvoice' => $invoice->id, 'sesskey' => sesskey()]),
                get_string('email_invoice_button', $component),
                'post'
            );
        }
    }

    $table->data[] = [
        s($invoice->invoicenumber),
        s((string) $invoice->buyername),
        format_float((float) $invoice->amount, 2),
        format_float((float) $invoice->gst, 2),
        s($invoice->currency),
        userdate($invoice->timecreated, $dateformat),
        $actions,
    ];
}

echo html_writer::table($table);
echo html_writer::tag('p', get_string('invoices_report_recent_note', $component));
echo $OUTPUT->footer();
