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
 * Learner and guardian attendance view for the EducheckoutSMS Platform.
 *
 * Shows the viewer their own attendance, or — for a consent-granted guardian
 * passing a ward's id — that ward's attendance. Read-only, kill-switch-gated.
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

use local_educheckoutsms_core\attendance\attendance_manager;
use local_educheckoutsms_core\guardian\guardian_manager;

require_login();

$component = 'local_educheckoutsms_core';
$learnerid = optional_param('learnerid', 0, PARAM_INT);
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/myattendance.php');

// Resolve whose attendance to show. Default to the viewer; a guardian may pass a
// ward's id, but only through a consent-granted link — an unrelated id is denied.
if (!$learnerid || $learnerid === (int) $USER->id) {
    $learnerid = (int) $USER->id;
} else {
    // A ward view is only available while the guardian portal is enabled, and
    // only through a consent-granted link — matching the guardian page and the
    // notifier, so disabling the portal closes this route too.
    if (
        !guardian_manager::is_enabled()
        || !guardian_manager::is_guardian_of((int) $USER->id, $learnerid)
    ) {
        throw new moodle_exception('myattendance_denied', $component);
    }
    $pageurl->param('learnerid', $learnerid);
}

$viewingward = $learnerid !== (int) $USER->id;

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('myattendance_heading', $component));
$PAGE->set_heading(get_string('myattendance_heading', $component));

echo $OUTPUT->header();

if ($viewingward) {
    $learner = \core_user::get_user($learnerid);
    $name = $learner ? fullname($learner) : get_string('guardian_user_deleted', $component);
    echo $OUTPUT->heading(get_string('myattendance_for', $component, $name));
} else {
    echo $OUTPUT->heading(get_string('myattendance_heading', $component));
}

// With attendance disabled there is nothing to show.
if (!attendance_manager::is_enabled()) {
    echo $OUTPUT->notification(get_string('attendance_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$marks = attendance_manager::get_for_learner($learnerid);
if (!$marks) {
    echo $OUTPUT->notification(get_string('myattendance_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$dateformat = get_string('strftimedatetime', 'langconfig');
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('session_col_title', $component),
    get_string('session_col_start', $component),
    get_string('attendance_col_status', $component),
    get_string('attendance_remarks', $component),
];

foreach ($marks as $mark) {
    $statuskey = 'attendance_status_' . $mark->status;
    $status = get_string_manager()->string_exists($statuskey, $component)
        ? get_string($statuskey, $component)
        : s($mark->status);

    $table->data[] = [
        s($mark->title),
        userdate($mark->starttime, $dateformat),
        $status,
        s((string) ($mark->remarks ?? '')),
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
