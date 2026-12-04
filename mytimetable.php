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
 * A user's personal timetable for the EducheckoutSMS Platform.
 *
 * Lists the upcoming sessions for the courses the logged-in user is enrolled
 * in, and offers an iCalendar (.ics) download of them. Gated by the
 * timetabling kill-switch.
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

use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;

require_login();

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/mytimetable.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('mytimetable_heading', $component));
$PAGE->set_heading(get_string('mytimetable_heading', $component));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mytimetable_heading', $component));

// With timetabling disabled there is nothing to show.
if (!schedule_manager::is_enabled()) {
    echo $OUTPUT->notification(get_string('timetabling_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('mytimetable_intro', $component));

// Upcoming sessions: those still running or yet to start.
$sessions = schedule_manager::get_for_user((int) $USER->id, time());

if (!$sessions) {
    echo $OUTPUT->notification(get_string('mytimetable_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->single_button(
    new moodle_url('/local/educheckoutsms_core/ical.php'),
    get_string('mytimetable_download', $component),
    'get'
);

$resources = resource_manager::get_all();
$dateformat = get_string('strftimedatetime', 'langconfig');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('session_col_title', $component),
    get_string('session_col_resource', $component),
    get_string('session_col_course', $component),
    get_string('session_col_start', $component),
    get_string('session_col_end', $component),
];

// Preload the referenced courses in one query, so the table does not run a
// query per row.
$coursemap = [];
foreach ($sessions as $session) {
    if (!empty($session->courseid)) {
        $coursemap[(int) $session->courseid] = true;
    }
}
$courserecords = $coursemap
    ? $DB->get_records_list('course', 'id', array_keys($coursemap), '', 'id, fullname')
    : [];

foreach ($sessions as $session) {
    $resourcename = isset($resources[$session->resourceid])
        ? s($resources[$session->resourceid]->name)
        : '—';

    $coursename = '—';
    if (!empty($session->courseid)) {
        $course = $courserecords[$session->courseid] ?? null;
        $coursename = $course
            ? format_string($course->fullname, true, ['context' => $context])
            : '—';
    }

    $table->data[] = [
        s($session->title),
        $resourcename,
        $coursename,
        userdate($session->starttime, $dateformat),
        userdate($session->endtime, $dateformat),
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
