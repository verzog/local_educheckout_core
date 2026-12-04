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
 * Attendance marking page for the EducheckoutSMS Platform.
 *
 * Without a session, lists the scheduled sessions to choose from. With one,
 * shows a register of the session's enrolled learners to mark.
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

use local_educheckoutsms_core\attendance\attendance_manager;
use local_educheckoutsms_core\attendance\form\attendance_form;
use local_educheckoutsms_core\timetabling\schedule_manager;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_attendance');

$component = 'local_educheckoutsms_core';
$sessionid = optional_param('sessionid', 0, PARAM_INT);
$pageurl   = new moodle_url('/local/educheckoutsms_core/attendance.php');
$PAGE->set_url($pageurl);

// The attendance kill-switch (CLAUDE.md §8) gates the whole surface.
if (!attendance_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('attendance', $component));
    echo $OUTPUT->notification(get_string('attendance_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// No session chosen: list the sessions to pick one to mark.
if (!$sessionid) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('attendance', $component));
    echo html_writer::tag('p', get_string('attendance_intro', $component));

    $sessions = schedule_manager::get_all();
    if (!$sessions) {
        echo $OUTPUT->notification(get_string('attendance_no_sessions', $component), 'info');
        echo $OUTPUT->footer();
        exit;
    }

    $dateformat = get_string('strftimedatetime', 'langconfig');
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('session_col_title', $component),
        get_string('session_col_course', $component),
        get_string('session_col_start', $component),
        get_string('session_col_actions', $component),
    ];

    // Preload the referenced course shortnames in one query, so the table does
    // not run a query per row. A course can be deleted after a session is
    // booked, so a missing id falls back to the raw id below.
    $coursemap = [];
    foreach ($sessions as $session) {
        if (!empty($session->courseid)) {
            $coursemap[(int) $session->courseid] = true;
        }
    }
    $courseshortnames = $coursemap
        ? $DB->get_records_list('course', 'id', array_keys($coursemap), '', 'id, shortname')
        : [];

    foreach ($sessions as $session) {
        $coursename = '—';
        if (!empty($session->courseid)) {
            $coursename = isset($courseshortnames[$session->courseid])
                ? s($courseshortnames[$session->courseid]->shortname)
                : (string) $session->courseid;
        }

        $markurl = new moodle_url($pageurl, ['sessionid' => $session->id]);
        $table->data[] = [
            s($session->title),
            $coursename,
            userdate($session->starttime, $dateformat),
            html_writer::link($markurl, get_string('attendance_mark', $component)),
        ];
    }

    echo html_writer::table($table);
    echo $OUTPUT->footer();
    exit;
}

// A session is chosen: mark its enrolled learners.
$session = schedule_manager::get($sessionid);
if (!$session) {
    redirect($pageurl);
}

$learners = attendance_manager::get_course_learners((int) ($session->courseid ?? 0));
$marks = attendance_manager::get_for_session($sessionid);
$sessionurl = new moodle_url($pageurl, ['sessionid' => $sessionid]);

// With no learners there is nothing to mark, so skip the empty register.
if (!$learners) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('attendance_for_session', $component, s($session->title)));
    echo $OUTPUT->notification(get_string('attendance_no_learners', $component), 'info');
    echo html_writer::link($pageurl, get_string('back'));
    echo $OUTPUT->footer();
    exit;
}

$mform = new attendance_form(
    $sessionurl->out(false),
    ['learners' => $learners, 'marks' => $marks]
);
$mform->set_data(['sessionid' => $sessionid]);

if ($mform->is_cancelled()) {
    redirect($pageurl);
} else if ($data = $mform->get_data()) {
    // Iterate the server-side roster, not the submitted keys, so a tampered
    // status for someone not on this session's roster is never recorded.
    $skipped = 0;
    foreach ($learners as $userid => $user) {
        $statuskey = "status_{$userid}";
        // A status select always submits a value, so a missing key means the
        // POST was truncated (e.g. a large register hitting max_input_vars).
        // Skip that learner rather than fabricate a "present" mark for a
        // control that never reached the server, leaving any existing mark.
        if (!isset($data->$statuskey)) {
            $skipped++;
            continue;
        }
        $remarks = isset($data->{"remarks_{$userid}"}) ? (string) $data->{"remarks_{$userid}"} : '';
        attendance_manager::mark($sessionid, (int) $userid, (string) $data->$statuskey, $remarks);
    }

    if ($skipped > 0) {
        redirect(
            $pageurl,
            get_string('attendance_saved_partial', $component, $skipped),
            null,
            notification::NOTIFY_WARNING
        );
    }
    redirect($pageurl, get_string('attendance_saved', $component), null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('attendance_for_session', $component, s($session->title)));
$mform->display();
echo $OUTPUT->footer();
