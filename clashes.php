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
 * Learner clash report for the EducheckoutSMS Platform timetable.
 *
 * Surfaces learners double-booked across overlapping sessions for different
 * courses — the clashes the conflict-free booking cannot prevent. Filterable to
 * exams, which is where a clash matters most.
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

use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;
use local_educheckoutsms_core\timetabling\clash_report;

admin_externalpage_setup('local_educheckoutsms_core_clashes');

$component = 'local_educheckoutsms_core';
$pageurl   = new moodle_url('/local/educheckoutsms_core/clashes.php');
$PAGE->set_url($pageurl);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('clashes', $component));

// The timetabling kill-switch (CLAUDE.md §8) gates the whole surface.
if (!schedule_manager::is_enabled()) {
    echo $OUTPUT->notification(get_string('timetabling_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('clashes_intro', $component));

// Filter by session type; "all" (empty) covers every kind.
$type = optional_param('type', '', PARAM_ALPHA);
$type = in_array($type, schedule_manager::types(), true) ? $type : '';

$options = ['' => get_string('clashes_filter_all', $component)];
foreach (schedule_manager::types() as $sessiontype) {
    $options[$sessiontype] = get_string('session_type_' . $sessiontype, $component);
}
$select = new single_select($pageurl, 'type', $options, $type, null);
$select->label = get_string('clashes_filter', $component);
echo $OUTPUT->render($select);

// Only future clashes are actionable.
$clashes = clash_report::find(time(), $type === '' ? null : $type);

if (!$clashes) {
    echo $OUTPUT->notification(get_string('clashes_none', $component), 'success');
    echo $OUTPUT->footer();
    exit;
}

$resources = resource_manager::get_all();
$dateformat = get_string('strftimedatetime', 'langconfig');

// Renders a session as "title (course) — start" for a clash cell.
$label = function (\stdClass $session) use ($resources, $component, $dateformat): string {
    global $DB;

    $course = $DB->get_field('course', 'shortname', ['id' => $session->courseid]);
    $resourcename = isset($resources[$session->resourceid]) ? $resources[$session->resourceid]->name : '';

    $parts = [$session->title];
    if ($course !== false) {
        $parts[] = '(' . $course . ')';
    }
    if ($resourcename !== '') {
        $parts[] = '· ' . $resourcename;
    }
    $parts[] = '· ' . userdate($session->starttime, $dateformat);

    return s(implode(' ', $parts));
};

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('clashes_col_first', $component),
    get_string('clashes_col_second', $component),
    get_string('clashes_col_learners', $component),
];

foreach ($clashes as $clash) {
    $table->data[] = [
        $label($clash->sessiona),
        $label($clash->sessionb),
        (int) $clash->learners,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
