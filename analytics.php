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
 * Outcome analytics dashboard for the EducheckoutSMS Platform.
 *
 * A read-only cross-domain view: headline figures plus attendance and issuance
 * charts. Kill-switch-gated.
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

use local_educheckoutsms_core\analytics\analytics_manager;

admin_externalpage_setup('local_educheckoutsms_core_analytics');

$component = 'local_educheckoutsms_core';
$download  = optional_param('download', '', PARAM_ALPHA);
$pageurl   = new moodle_url('/local/educheckoutsms_core/analytics.php');
$PAGE->set_url($pageurl);

// The analytics kill-switch (CLAUDE.md §8) gates the whole surface, including
// the export, so a disabled dashboard exposes no data through the CSV route.
if (!analytics_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('analytics_dashboard', $component));
    echo $OUTPUT->notification(get_string('analytics_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$overview = analytics_manager::overview();
$attendance = $overview->attendance;

// The headline metric/value pairs, shared by the CSV export and the on-screen
// table so the two never drift apart.
$metrics = [
    [
        get_string('analytics_metric_attendance', $component),
        $attendance->rate === null ? '—' : $attendance->rate . '%',
    ],
    [
        get_string('analytics_metric_arrears_learners', $component),
        $overview->arrears->learners,
    ],
    [
        get_string('analytics_metric_arrears_amount', $component),
        format_float($overview->arrears->outstanding, 2),
    ],
    [
        get_string('analytics_metric_certificates', $component),
        $overview->certificates,
    ],
    [
        get_string('analytics_metric_enrolments', $component),
        $overview->enrolments,
    ],
];

// CSV export of the headline figures: stream before any page output, then stop.
if ($download === 'csv') {
    $columns = [
        'metric' => get_string('analytics_col_metric', $component),
        'value'  => get_string('analytics_col_value', $component),
    ];
    $rows = [];
    foreach ($metrics as $metric) {
        $rows[] = ['metric' => $metric[0], 'value' => $metric[1]];
    }
    \core\dataformat::download_data('analytics-overview', 'csv', $columns, $rows);
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('analytics_dashboard', $component));
echo html_writer::tag('p', get_string('analytics_intro', $component));

// Headline figures.
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('analytics_col_metric', $component),
    get_string('analytics_col_value', $component),
];
$table->data = $metrics;
echo html_writer::table($table);

// Offer the same headline figures as a CSV download.
echo $OUTPUT->single_button(
    new moodle_url($pageurl, ['download' => 'csv']),
    get_string('analytics_download', $component),
    'get'
);

// Attendance breakdown — only meaningful once something has been marked.
if ($attendance->marked > 0) {
    $pie = new \core\chart_pie();
    $pie->set_title(get_string('analytics_attendance_breakdown', $component));
    $pie->set_labels([
        get_string('attendance_status_present', $component),
        get_string('attendance_status_absent', $component),
        get_string('attendance_status_late', $component),
        get_string('attendance_status_excused', $component),
    ]);
    $pie->add_series(new \core\chart_series(
        get_string('attendance', $component),
        [$attendance->present, $attendance->absent, $attendance->late, $attendance->excused]
    ));
    echo $OUTPUT->render($pie);
}

// Attendance rate by month.
$attendancetrend = analytics_manager::attendance_trend();
$line = new \core\chart_line();
$line->set_title(get_string('analytics_attendance_trend', $component));
$line->set_labels(array_keys($attendancetrend));
$line->add_series(new \core\chart_series(
    get_string('analytics_metric_attendance', $component),
    array_values($attendancetrend)
));
echo $OUTPUT->render($line);

// Certificates issued by month.
$certificatestrend = analytics_manager::certificates_trend();
$bar = new \core\chart_bar();
$bar->set_title(get_string('analytics_certificates_trend', $component));
$bar->set_labels(array_keys($certificatestrend));
$bar->add_series(new \core\chart_series(
    get_string('analytics_metric_certificates', $component),
    array_values($certificatestrend)
));
echo $OUTPUT->render($bar);

echo $OUTPUT->footer();
