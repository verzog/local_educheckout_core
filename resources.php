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
 * Bookable resources management page for the EducheckoutSMS Platform.
 *
 * Lists the rooms, equipment, and faculty a schedule can book, and offers add,
 * edit, and delete. Deleting a resource is intended for one never scheduled;
 * the later schedule manager will guard a resource that has bookings.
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

admin_externalpage_setup('local_educheckoutsms_core_resources');

$component = 'local_educheckoutsms_core';
$pageurl   = new moodle_url('/local/educheckoutsms_core/resources.php');
$PAGE->set_url($pageurl);

// The timetabling kill-switch (CLAUDE.md §8) gates the whole surface, admin
// included: with it off the resource pages are unavailable.
if (!resource_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('resources', $component));
    echo $OUTPUT->notification(get_string('timetabling_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Delete action: confirmation first, then a sesskey-checked delete.
$delete  = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
if ($delete) {
    $resource = resource_manager::get($delete);
    if (!$resource) {
        redirect($pageurl);
    }

    // A resource with scheduled sessions cannot be deleted: the sessions
    // reference it, so removing it would orphan them. Retire it (untick
    // Bookable) instead to stop new bookings while keeping the history.
    if (schedule_manager::get_for_resource($delete)) {
        redirect($pageurl, get_string('resource_has_sessions', $component), null, notification::NOTIFY_ERROR);
    }

    if ($confirm && data_submitted() && confirm_sesskey()) {
        resource_manager::delete($delete);
        redirect($pageurl, get_string('resource_deleted', $component), null, notification::NOTIFY_SUCCESS);
    }

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('resource_delete_confirm', $component, s($resource->name)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('resources', $component));
echo html_writer::tag('p', get_string('resources_intro', $component));

echo $OUTPUT->single_button(
    new moodle_url('/local/educheckoutsms_core/resource_edit.php'),
    get_string('resource_add', $component),
    'get'
);

$resources = resource_manager::get_all();
if (!$resources) {
    echo $OUTPUT->notification(get_string('resources_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$yes = get_string('yes');
$no  = get_string('no');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('resource_col_name', $component),
    get_string('resource_col_type', $component),
    get_string('resource_col_capacity', $component),
    get_string('resource_col_location', $component),
    get_string('resource_col_active', $component),
    get_string('resource_col_actions', $component),
];

foreach ($resources as $resource) {
    $typekey = 'resource_type_' . $resource->type;
    $type = get_string_manager()->string_exists($typekey, $component)
        ? get_string($typekey, $component)
        : s($resource->type);

    $editurl = new moodle_url('/local/educheckoutsms_core/resource_edit.php', ['id' => $resource->id]);
    $delurl  = new moodle_url($pageurl, ['delete' => $resource->id]);
    $actions = $OUTPUT->action_icon($editurl, new pix_icon('t/edit', get_string('edit')))
        . ' ' . $OUTPUT->action_icon($delurl, new pix_icon('t/delete', get_string('delete')));

    $table->data[] = [
        s($resource->name),
        $type,
        $resource->capacity !== null ? (int) $resource->capacity : '—',
        $resource->location !== null && $resource->location !== '' ? s($resource->location) : '—',
        $resource->active ? $yes : $no,
        $actions,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
