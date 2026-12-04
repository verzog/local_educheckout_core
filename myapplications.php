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
 * A learner's own course applications for the EducheckoutSMS Platform.
 *
 * Lists the logged-in learner's applications with their current status and,
 * for one that is still live, a Withdraw action behind a confirmation step. A
 * learner may only see and withdraw their own applications.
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

use local_educheckoutsms_core\admission\application_manager;
use core\output\notification;

require_login();

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/myapplications.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('myapplications_heading', $component));
$PAGE->set_heading(get_string('myapplications_heading', $component));

$userid = (int) $USER->id;

// Withdraw action: only the applicant may withdraw, and only a still-live
// application. A first click without a sesskey shows a confirmation page.
$action = optional_param('action', '', PARAM_ALPHA);
$id     = optional_param('id', 0, PARAM_INT);
if ($action === 'withdraw' && $id) {
    $app = application_manager::get($id);
    if (!$app || (int) $app->userid !== $userid) {
        redirect($pageurl, get_string('application_not_found', $component), null, notification::NOTIFY_ERROR);
    }

    if (!confirm_sesskey()) {
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('myapplications_heading', $component));
        echo $OUTPUT->confirm(
            get_string('application_withdraw_confirm', $component),
            new moodle_url($pageurl, ['action' => 'withdraw', 'id' => $id, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    if (application_manager::withdraw($id)) {
        redirect($pageurl, get_string('application_withdrawn', $component), null, notification::NOTIFY_SUCCESS);
    }
    redirect($pageurl, get_string('application_not_withdrawable', $component), null, notification::NOTIFY_ERROR);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('myapplications_heading', $component));
echo html_writer::tag('p', get_string('myapplications_intro', $component));

// Offer the Apply button only while admissions are open; existing
// applications stay visible either way.
if (application_manager::is_enabled()) {
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/educheckoutsms_core/apply.php'),
            get_string('application_apply_heading', $component),
            ['class' => 'btn btn-primary']
        ),
        'mb-3'
    );
}

$applications = application_manager::get_for_user($userid);

if (!$applications) {
    echo $OUTPUT->notification(get_string('myapplications_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$dateformat = get_string('strftimedate', 'langconfig');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('application_col_course', $component),
    get_string('application_col_status', $component),
    get_string('application_col_submitted', $component),
    get_string('application_col_actions', $component),
];

// Preload the referenced courses in one query, so the table does not run a
// query per row.
$coursemap = [];
foreach ($applications as $app) {
    if (!empty($app->courseid)) {
        $coursemap[(int) $app->courseid] = true;
    }
}
$courserecords = $coursemap
    ? $DB->get_records_list('course', 'id', array_keys($coursemap), '', 'id, fullname')
    : [];

foreach ($applications as $app) {
    // Resolve the course name defensively: a course can be deleted after an
    // application is lodged, so a missing record shows a placeholder.
    $courserecord = $courserecords[$app->courseid] ?? null;
    $course = $courserecord
        ? format_string($courserecord->fullname, true, ['context' => $context])
        : get_string('application_course_deleted', $component);

    $statuskey = 'application_status_' . $app->status;
    $status = get_string_manager()->string_exists($statuskey, $component)
        ? get_string($statuskey, $component)
        : s($app->status);

    // Only a still-live application offers a Withdraw link.
    $actions = '';
    if (in_array($app->status, application_manager::ACTIVE_STATUSES, true)) {
        $actions = html_writer::link(
            new moodle_url($pageurl, ['action' => 'withdraw', 'id' => $app->id]),
            get_string('application_withdraw', $component)
        );
    }

    $table->data[] = [
        $course,
        $status,
        $app->timesubmitted ? userdate($app->timesubmitted, $dateformat) : '—',
        $actions,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();

/**
 * Returns a safe display name for a course, or a placeholder if it is gone.
 *
 * @param  int    $courseid The course id stored on the application.
 * @return string           The formatted course name, or a deleted-course label.
 */
function get_course_display_name(int $courseid): string {
    global $DB;

    $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname', IGNORE_MISSING);
    if (!$course) {
        return get_string('application_course_deleted', 'local_educheckoutsms_core');
    }

    return format_string($course->fullname, true, ['context' => context_system::instance()]);
}
