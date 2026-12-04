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
 * A learner's own tax invoices for the EducheckoutSMS Platform.
 *
 * Lists the invoices generated for the logged-in user, each with a download
 * link. The stored PDFs stay behind the access-controlled pluginfile callback,
 * which already limits an invoice to its buyer or a payment manager.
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

use local_educheckoutsms_core\invoice\manager;

require_login();

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/myinvoices.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('myinvoices_heading', $component));
$PAGE->set_heading(get_string('myinvoices_heading', $component));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('myinvoices_heading', $component));
echo html_writer::tag('p', get_string('myinvoices_intro', $component));

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/educheckoutsms_core/myfees.php'),
        get_string('myinvoices_fees_link', $component)
    ),
    'mb-3'
);

$invoices = manager::get_for_user((int) $USER->id);

if (!$invoices) {
    echo $OUTPUT->notification(get_string('myinvoices_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('invoice_col_number', $component),
    get_string('report_col_amount', $component),
    get_string('report_col_gst', $component),
    get_string('report_col_currency', $component),
    get_string('report_col_date', $component),
    get_string('report_col_actions', $component),
];

$dateformat = get_string('strftimedatetimeshort', 'langconfig');

foreach ($invoices as $invoice) {
    $fileurl = moodle_url::make_pluginfile_url(
        $context->id,
        $component,
        manager::FILEAREA,
        $invoice->id,
        '/',
        manager::filename($invoice->invoicenumber),
        true
    );

    $table->data[] = [
        s($invoice->invoicenumber),
        format_float((float) $invoice->amount, 2),
        format_float((float) $invoice->gst, 2),
        s($invoice->currency),
        userdate($invoice->timecreated, $dateformat),
        html_writer::link($fileurl, get_string('invoice_download', $component)),
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
