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
 * Attendance register/summary report for the EducheckoutSMS Platform.
 *
 * Pick a course to see a per-learner attendance summary across its sessions,
 * with a CSV download. Read-only, kill-switch-gated.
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
use local_educheckoutsms_core\timetabling\schedule_manager;

admin_externalpage_setup('local_educheckoutsms_core_attendance_report');

$component = 'local_educheckoutsms_core';
$courseid  = optional_param('courseid', 0, PARAM_INT);
$download  = optional_param('download', '', PARAM_ALPHA);
$pageurl   = new moodle_url('/local/educheckoutsms_core/attendance_report.php');
$PAGE->set_url($pageurl);

// The attendance kill-switch (CLAUDE.md §8) gates the whole surface.
if (!attendance_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('attendance_report', $component));
    echo $OUTPUT->notification(get_string('attendance_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Courses that have at least one scheduled session, resolved to names. A course
// can be deleted after its sessions were booked, so a missing name falls back
// to the id and such courses are still listed (their sessions still exist).
$courseoptions = [];
$courseids = $DB->get_fieldset_sql(
    "SELECT DISTINCT courseid
       FROM {" . schedule_manager::TABLE . "}
      WHERE courseid IS NOT NULL
   ORDER BY courseid ASC"
);
$courserecords = $courseids
    ? $DB->get_records_list('course', 'id', $courseids, '', 'id, shortname')
    : [];
foreach ($courseids as $id) {
    $courseoptions[$id] = isset($courserecords[$id]) ? $courserecords[$id]->shortname : (string) $id;
}

// A valid, chosen course produces the summary rows shared by the CSV export and
// the on-screen table.
$summary = ($courseid && isset($courseoptions[$courseid]))
    ? attendance_manager::course_summary($courseid)
    : [];

// CSV export: stream before any page output, then stop.
if ($download === 'csv' && $summary) {
    $columns = [
        'learner' => get_string('attendance_col_learner', $component),
        'present' => get_string('attendance_status_present', $component),
        'absent'  => get_string('attendance_status_absent', $component),
        'late'    => get_string('attendance_status_late', $component),
        'excused' => get_string('attendance_status_excused', $component),
        'rate'    => get_string('attendance_col_rate', $component),
    ];
    $rows = [];
    foreach ($summary as $row) {
        $rows[] = [
            'learner' => fullname($row->user),
            'present' => $row->present,
            'absent'  => $row->absent,
            'late'    => $row->late,
            'excused' => $row->excused,
            'rate'    => $row->rate === null ? '' : $row->rate,
        ];
    }
    \core\dataformat::download_data(
        'attendance-' . $courseoptions[$courseid],
        'csv',
        $columns,
        $rows
    );
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('attendance_report', $component));
echo html_writer::tag('p', get_string('attendance_report_intro', $component));

if (!$courseoptions) {
    echo $OUTPUT->notification(get_string('attendance_report_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Course picker: reloads the page for the chosen course.
echo $OUTPUT->single_select(
    $pageurl,
    'courseid',
    $courseoptions,
    $courseid,
    ['' => get_string('attendance_report_pick', $component)],
    'coursefilter'
);

if (!$courseid || !isset($courseoptions[$courseid])) {
    echo $OUTPUT->footer();
    exit;
}

if (!$summary) {
    echo $OUTPUT->notification(get_string('attendance_report_empty', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('attendance_col_learner', $component),
    get_string('attendance_status_present', $component),
    get_string('attendance_status_absent', $component),
    get_string('attendance_status_late', $component),
    get_string('attendance_status_excused', $component),
    get_string('attendance_col_rate', $component),
];

foreach ($summary as $row) {
    $table->data[] = [
        s(fullname($row->user)),
        $row->present,
        $row->absent,
        $row->late,
        $row->excused,
        $row->rate === null ? '—' : $row->rate . '%',
    ];
}

echo html_writer::table($table);

// Offer the same summary as a CSV download.
echo $OUTPUT->single_button(
    new moodle_url($pageurl, ['courseid' => $courseid, 'download' => 'csv']),
    get_string('attendance_report_download', $component),
    'get'
);

echo $OUTPUT->footer();
