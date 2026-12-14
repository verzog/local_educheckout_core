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
 * Session schedule management page for the EducheckoutSMS Platform.
 *
 * Lists the sessions booked against resources and offers add, edit, and delete.
 * The schedule manager guarantees no resource is double-booked.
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
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_schedule');

$component = 'local_educheckoutsms_core';
$pageurl   = new moodle_url('/local/educheckoutsms_core/schedule.php');
$PAGE->set_url($pageurl);

// The timetabling kill-switch (CLAUDE.md §8) gates the whole surface.
if (!schedule_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('schedule', $component));
    echo $OUTPUT->notification(get_string('timetabling_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Delete action: confirmation first, then a sesskey-checked delete.
$delete  = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
if ($delete) {
    $session = schedule_manager::get($delete);
    if (!$session) {
        redirect($pageurl);
    }

    if ($confirm && data_submitted() && confirm_sesskey()) {
        schedule_manager::delete($delete);
        redirect($pageurl, get_string('session_deleted', $component), null, notification::NOTIFY_SUCCESS);
    }

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('session_delete_confirm', $component, s($session->title)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('schedule', $component));
echo html_writer::tag('p', get_string('schedule_intro', $component));

// A session can only be booked when a bookable resource exists; the button is
// offered only then. Existing sessions stay visible either way, so a session on
// a since-retired resource can still be edited or deleted.
if (resource_manager::get_all(true)) {
    echo $OUTPUT->single_button(
        new moodle_url('/local/educheckoutsms_core/session_edit.php'),
        get_string('session_add', $component),
        'get'
    );
} else {
    echo $OUTPUT->notification(get_string('schedule_no_resources', $component), 'warning');
}

$sessions = schedule_manager::get_all();
if (!$sessions) {
    echo $OUTPUT->notification(get_string('schedule_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// All resources (active and retired) keyed by id, so a session on a retired
// resource still shows its name.
$resources = resource_manager::get_all();
$dateformat = get_string('strftimedatetime', 'langconfig');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('session_col_title', $component),
    get_string('session_col_type', $component),
    get_string('session_col_resource', $component),
    get_string('session_col_course', $component),
    get_string('session_col_start', $component),
    get_string('session_col_end', $component),
    get_string('session_col_actions', $component),
];

// Preload the referenced course shortnames in one query, so the table does not
// run a query per row. A course can be deleted after a session is booked, so a
// missing id falls back to the raw id below.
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
    $resourcename = isset($resources[$session->resourceid])
        ? s($resources[$session->resourceid]->name)
        : '—';

    $typekey = 'session_type_' . $session->sessiontype;
    $type = get_string_manager()->string_exists($typekey, $component)
        ? get_string($typekey, $component)
        : s($session->sessiontype);

    $coursename = '—';
    if (!empty($session->courseid)) {
        $coursename = isset($courseshortnames[$session->courseid])
            ? s($courseshortnames[$session->courseid]->shortname)
            : (string) $session->courseid;
    }

    $editurl = new moodle_url('/local/educheckoutsms_core/session_edit.php', ['id' => $session->id]);
    $delurl  = new moodle_url($pageurl, ['delete' => $session->id]);
    $actions = $OUTPUT->action_icon($editurl, new pix_icon('t/edit', get_string('edit')))
        . ' ' . $OUTPUT->action_icon($delurl, new pix_icon('t/delete', get_string('delete')));

    $table->data[] = [
        s($session->title),
        $type,
        $resourcename,
        $coursename,
        userdate($session->starttime, $dateformat),
        userdate($session->endtime, $dateformat),
        $actions,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
