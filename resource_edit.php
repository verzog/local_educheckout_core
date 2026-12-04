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
 * Create and edit bookable resources for the EducheckoutSMS Platform.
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
use local_educheckoutsms_core\timetabling\form\resource_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_resources');

$id        = optional_param('id', 0, PARAM_INT);
$component = 'local_educheckoutsms_core';
$listurl   = new moodle_url('/local/educheckoutsms_core/resources.php');
$editurl   = new moodle_url('/local/educheckoutsms_core/resource_edit.php', ['id' => $id]);
$PAGE->set_url($editurl);

// The timetabling kill-switch (CLAUDE.md §8) gates the whole surface: with it
// off, resources cannot be created or edited.
if (!resource_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('resources', $component));
    echo $OUTPUT->notification(get_string('timetabling_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

if ($id) {
    $resource = resource_manager::get($id);
    if (!$resource) {
        redirect($listurl);
    }
    // A null capacity maps to a blank field, kept distinct from a stored 0.
    $resource->capacity = $resource->capacity ?? '';
    $resource->location = $resource->location ?? '';
} else {
    $resource = (object) [
        'id'     => 0,
        'type'   => resource_manager::TYPE_ROOM,
        'active' => 1,
    ];
}

$mform = new resource_form($editurl->out(false));
$mform->set_data($resource);

if ($mform->is_cancelled()) {
    redirect($listurl);
} else if ($data = $mform->get_data()) {
    // The manager normalises the type, capacity, and location on save.
    resource_manager::save($data);
    redirect($listurl, get_string('resource_saved', $component), null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'resource_edit' : 'resource_add', $component));
$mform->display();
echo $OUTPUT->footer();
