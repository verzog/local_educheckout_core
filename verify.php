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
 * Public certificate verification page for the EducheckoutSMS Platform.
 *
 * Anyone with a verification code can confirm a certificate is genuine and
 * current. Shows the holder, course, and dates for a valid code. The stored
 * PDF stays behind the access-controlled pluginfile callback — a download link
 * appears only for the holder or a certificate manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Public page: anyone holding a verification code may confirm a certificate,
// so there is deliberately no login requirement on this page.
// Security-lint: ignore S1 (public verification page; gated by the per-certificate code, not a login).
// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
// The conditional include is not recognised by moodle.Files.MoodleInternal,
// which only accepts an unconditional config.php require as the first statement;
// it is suppressed around the block below since config.php is in fact included
// before any other change in global state.
// phpcs:disable moodle.Files.MoodleInternal
if (file_exists(__DIR__ . '/../../config.php')) {
    require(__DIR__ . '/../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing
} else {
    require(__DIR__ . '/../../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing
}
// phpcs:enable moodle.Files.MoodleInternal

// Verification codes are UUID-style (hex and hyphens), so constrain the public
// parameter to that shape rather than accepting raw text. This keeps malformed
// input — including embedded NUL bytes that PostgreSQL rejects — away from the
// database lookup. Anything longer than the stored column cannot match.
$code = optional_param('code', '', PARAM_ALPHANUMEXT);
if (\core_text::strlen($code) > 64) {
    $code = '';
}

$component = 'local_educheckoutsms_core';
$context   = \context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/verify.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('verify_heading', $component));
$PAGE->set_heading(get_string('verify_heading', $component));

// Manager action: email the certificate to its recipient as a PDF attachment.
// Handled before any output so it can redirect. Guarded by login, the manage
// capability, and sesskey; the messenger enforces the email kill-switch.
$action = optional_param('action', '', PARAM_ALPHA);
if (
    $action === 'email'
    && $code !== ''
    && isloggedin()
    && !isguestuser()
    && has_capability('local/educheckoutsms_core:managecertificates', $context)
    && confirm_sesskey()
) {
    $details = \local_educheckoutsms_core\certificate\verifier::describe($code);
    $sent = $details
        ? \local_educheckoutsms_core\messenger::email_certificate((int) $details->id)
        : false;

    if ($sent) {
        redirect(
            new moodle_url($pageurl, ['code' => $code]),
            get_string('email_certificate_sent', $component, s($details->holdername)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    redirect(
        new moodle_url($pageurl, ['code' => $code]),
        get_string('email_certificate_failed', $component),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('verify_heading', $component));
echo html_writer::tag('p', get_string('verify_intro', $component));

// Verification form — submits the code back to this page.
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $pageurl->out(false)]);
echo html_writer::tag('label', get_string('verify_code_label', $component), ['for' => 'code']);
echo ' ';
echo html_writer::empty_tag('input', [
    'type'  => 'text',
    'id'    => 'code',
    'name'  => 'code',
    'value' => s($code),
    'size'  => 40,
]);
echo ' ';
echo html_writer::empty_tag('input', [
    'type'  => 'submit',
    'value' => get_string('verify_submit', $component),
    'class' => 'btn btn-primary',
]);
echo html_writer::end_tag('form');

if ($code !== '') {
    $details = \local_educheckoutsms_core\certificate\verifier::describe($code);

    if (!$details) {
        echo $OUTPUT->notification(get_string('verify_invalid', $component), 'error');
    } else {
        echo $OUTPUT->notification(get_string('verify_valid', $component), 'success');

        $dateformat = get_string('strftimedaydate', 'langconfig');

        $table = new html_table();
        $table->attributes['class'] = 'generaltable';
        $table->data = [
            [get_string('verify_holder', $component), s($details->holdername)],
        ];
        if ($details->coursename !== '') {
            $table->data[] = [get_string('verify_course', $component), s($details->coursename)];
        }
        $table->data[] = [
            get_string('verify_issued', $component),
            userdate($details->timecreated, $dateformat),
        ];
        if (!empty($details->timeexpiry)) {
            $table->data[] = [
                get_string('certificate_expires', $component),
                userdate($details->timeexpiry, $dateformat),
            ];
        }
        echo html_writer::table($table);

        // Offer the stored document to the holder or a certificate manager only.
        $canmanage = has_capability('local/educheckoutsms_core:managecertificates', $context);
        if (isloggedin() && !isguestuser() && ((int) $details->userid === (int) $USER->id || $canmanage)) {
            $fileurl = \moodle_url::make_pluginfile_url(
                $context->id,
                $component,
                \local_educheckoutsms_core\certificate\manager::FILEAREA,
                $details->id,
                '/',
                'certificate-' . $details->code . '.pdf',
                true
            );
            echo html_writer::link(
                $fileurl,
                get_string('certificate_download', $component),
                ['class' => 'btn btn-secondary']
            );

            // A manager can email the certificate to its recipient as a PDF,
            // but only when platform email is switched on.
            if ($canmanage && \local_educheckoutsms_core\messenger::is_enabled()) {
                echo ' ';
                echo $OUTPUT->single_button(
                    new moodle_url($pageurl, [
                        'code'    => $details->code,
                        'action'  => 'email',
                        'sesskey' => sesskey(),
                    ]),
                    get_string('email_certificate_button', $component),
                    'post'
                );
            }
        }
    }
}

echo $OUTPUT->footer();
