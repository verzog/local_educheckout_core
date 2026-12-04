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
 * Landing page after a hosted checkout for the EducheckoutSMS Platform.
 *
 * The customer arrives here after paying or cancelling on the provider's
 * hosted page. It shows a status notice only — settlement is recorded by the
 * webhook handler, never by this redirect, so nothing here trusts the browser.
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

require_login();

$status = optional_param('status', 'success', PARAM_ALPHA);

$component = 'local_educheckoutsms_core';
$context   = \context_system::instance();

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/educheckoutsms_core/payment_return.php', ['status' => $status]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('payment_return_heading', $component));
$PAGE->set_heading(get_string('payment_return_heading', $component));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('payment_return_heading', $component));

if ($status === 'cancelled') {
    echo $OUTPUT->notification(get_string('payment_return_cancelled', $component), 'warning');
} else {
    // Deliberately "being processed", not "complete": settlement is confirmed
    // asynchronously by the webhook handler, not by this browser redirect.
    echo $OUTPUT->notification(get_string('payment_return_success', $component), 'info');

    // The tax invoice is generated on settlement, so it may not exist yet; the
    // link lets the buyer find it once the payment settles.
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/educheckoutsms_core/myinvoices.php'),
            get_string('payment_return_invoices_link', $component)
        ),
        'mb-3'
    );
}

echo $OUTPUT->continue_button(new moodle_url('/'));
echo $OUTPUT->footer();
