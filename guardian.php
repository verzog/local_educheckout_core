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
 * The guardian portal for the EducheckoutSMS Platform.
 *
 * A read-only view for a guardian: they pick one of the learners they are
 * linked to and see that learner's fee balance, tax invoices, course
 * applications, and certificates. Access is limited to the guardian's own
 * linked learners and gated by the guardian kill-switch. The guardian can view
 * but never change anything here.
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

use local_educheckoutsms_core\guardian\guardian_manager;
use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\invoice\manager as invoice_manager;
use local_educheckoutsms_core\admission\application_manager;
use local_educheckoutsms_core\certificate\manager as certificate_manager;
use local_educheckoutsms_core\attendance\attendance_manager;

require_login();

// A shared guest session must never reach a learner's private dashboard, even
// if the guest account were mistakenly linked as a guardian.
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/guardian.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('guardian_portal', $component));
$PAGE->set_heading(get_string('guardian_portal', $component));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('guardian_portal', $component));

// With the portal disabled there is nothing for a guardian to see.
if (!guardian_manager::is_enabled()) {
    echo $OUTPUT->notification(get_string('guardian_portal_unavailable', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$wards = guardian_manager::get_ward_users((int) $USER->id);
if (!$wards) {
    echo $OUTPUT->notification(get_string('guardian_portal_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Choose which linked learner to view; default to the first. Validating the id
// against the ward records (not just the link table) means a crafted or stale
// id — including a link whose learner row no longer exists — always falls back
// to a learner this guardian can actually see, and guarantees $wards[$learnerid].
$learnerid = optional_param('learnerid', 0, PARAM_INT);
if (!isset($wards[$learnerid])) {
    $learnerid = (int) reset($wards)->id;
}

// Learner picker (only when the guardian follows more than one).
if (count($wards) > 1) {
    $options = [];
    foreach ($wards as $ward) {
        $options[$ward->id] = fullname($ward);
    }
    $select = new \single_select($pageurl, 'learnerid', $options, $learnerid, null);
    $select->label = get_string('guardian_choose_learner', $component);
    echo $OUTPUT->render($select);
}

$learner = $wards[$learnerid];
echo $OUTPUT->heading(fullname($learner), 3);

$dateformat = get_string('strftimedate', 'langconfig');

// Resolves a course name defensively: a course can be deleted after a record
// referencing it is created, so a missing record shows a placeholder.
$coursename = function (int $courseid) use ($context, $component): string {
    global $DB;

    $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname', IGNORE_MISSING);
    if (!$course) {
        return get_string('application_course_deleted', $component);
    }

    return format_string($course->fullname, true, ['context' => $context]);
};

// Fees: the learner's outstanding balance and charges.
echo $OUTPUT->heading(get_string('guardian_section_fees', $component), 4);
if (charge_manager::is_enabled() || charge_manager::get_for_user($learnerid)) {
    $balance = charge_manager::balance($learnerid);
    echo html_writer::tag(
        'p',
        get_string('myfees_balance', $component, format_float($balance, 2)),
        ['class' => 'lead']
    );

    $outstanding = charge_manager::get_outstanding_for_user($learnerid);
    if ($outstanding) {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable';
        $table->head = [
            get_string('charge_col_description', $component),
            get_string('charge_col_amount', $component),
            get_string('charge_col_outstanding', $component),
            get_string('charge_col_duedate', $component),
        ];
        foreach ($outstanding as $charge) {
            $table->data[] = [
                s((string) ($charge->description ?? '')),
                format_float((float) $charge->amount, 2),
                format_float(charge_manager::outstanding_amount($charge), 2),
                $charge->duedate ? userdate($charge->duedate, $dateformat) : '—',
            ];
        }
        echo html_writer::table($table);
    } else {
        echo html_writer::tag('p', get_string('guardian_fees_none', $component));
    }
} else {
    echo html_writer::tag('p', get_string('guardian_fees_none', $component));
}

// Invoices: a read-only list (documents stay behind the buyer-only download).
echo $OUTPUT->heading(get_string('guardian_section_invoices', $component), 4);
$invoices = invoice_manager::get_for_user($learnerid);
if ($invoices) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('invoice_col_number', $component),
        get_string('report_col_amount', $component),
        get_string('report_col_currency', $component),
        get_string('report_col_date', $component),
    ];
    foreach ($invoices as $invoice) {
        $table->data[] = [
            s($invoice->invoicenumber),
            format_float((float) $invoice->amount, 2),
            s($invoice->currency),
            userdate($invoice->timecreated, $dateformat),
        ];
    }
    echo html_writer::table($table);
} else {
    echo html_writer::tag('p', get_string('guardian_invoices_none', $component));
}

// Applications: the learner's course applications and their status.
echo $OUTPUT->heading(get_string('guardian_section_applications', $component), 4);
$applications = application_manager::get_for_user($learnerid);
if ($applications) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('application_col_course', $component),
        get_string('application_col_status', $component),
        get_string('application_col_submitted', $component),
    ];
    foreach ($applications as $application) {
        $statuskey = 'application_status_' . $application->status;
        $status = get_string_manager()->string_exists($statuskey, $component)
            ? get_string($statuskey, $component)
            : s($application->status);
        $table->data[] = [
            $coursename($application->courseid),
            $status,
            $application->timesubmitted ? userdate($application->timesubmitted, $dateformat) : '—',
        ];
    }
    echo html_writer::table($table);
} else {
    echo html_writer::tag('p', get_string('guardian_applications_none', $component));
}

// Certificates: the learner's issued certificates, each with a public verify link.
echo $OUTPUT->heading(get_string('guardian_section_certificates', $component), 4);
$certificates = certificate_manager::get_for_user($learnerid);
if ($certificates) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('application_col_course', $component),
        get_string('report_col_date', $component),
        get_string('report_col_actions', $component),
    ];
    foreach ($certificates as $certificate) {
        $verify = html_writer::link(
            new moodle_url('/local/educheckoutsms_core/verify.php', ['code' => $certificate->code]),
            get_string('certificate_verify', $component)
        );
        // Render from the certificate's immutable course-name snapshot, not a
        // live lookup: the snapshot is authoritative and courseid may be null
        // for a course-less certificate (which the int-typed closure rejects).
        $certcourse = (string) ($certificate->coursename ?? '');
        $table->data[] = [
            $certcourse !== '' ? s($certcourse) : '—',
            userdate($certificate->timecreated, $dateformat),
            $verify,
        ];
    }
    echo html_writer::table($table);
} else {
    echo html_writer::tag('p', get_string('guardian_certificates_none', $component));
}

// Attendance: a link to the learner's full attendance record, shown only while
// attendance is enabled. The record itself lives on the shared view page.
if (attendance_manager::is_enabled()) {
    echo $OUTPUT->heading(get_string('guardian_section_attendance', $component), 4);
    echo html_writer::tag('p', html_writer::link(
        new moodle_url('/local/educheckoutsms_core/myattendance.php', ['learnerid' => $learnerid]),
        get_string('myattendance_view', $component)
    ));
}

echo $OUTPUT->footer();
