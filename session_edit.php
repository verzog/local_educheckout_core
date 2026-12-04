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
 * Create and edit scheduled sessions for the EducheckoutSMS Platform.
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

use local_educheckoutsms_core\timetabling\schedule_manager;
use local_educheckoutsms_core\timetabling\form\session_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_schedule');

$id        = optional_param('id', 0, PARAM_INT);
$component = 'local_educheckoutsms_core';
$listurl   = new moodle_url('/local/educheckoutsms_core/schedule.php');
$editurl   = new moodle_url('/local/educheckoutsms_core/session_edit.php', ['id' => $id]);
$PAGE->set_url($editurl);

// The timetabling kill-switch (CLAUDE.md §8) gates the whole surface.
if (!schedule_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('schedule', $component));
    echo $OUTPUT->notification(get_string('timetabling_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

if ($id) {
    $session = schedule_manager::get($id);
    if (!$session) {
        redirect($listurl);
    }
    // A null course maps to the "none" sentinel the course element uses.
    $session->courseid = $session->courseid ?? 0;
} else {
    // Default a new session to the next whole hour for a one-hour window.
    $start = (int) (ceil(time() / HOURSECS) * HOURSECS);
    $session = (object) [
        'id'        => 0,
        'courseid'  => 0,
        'starttime' => $start,
        'endtime'   => $start + HOURSECS,
    ];
}

// Pass the session's current resource so the form keeps it selectable even if
// that resource has been retired since the booking was made.
$mform = new session_form(
    $editurl->out(false),
    ['currentresourceid' => (int) ($session->resourceid ?? 0)]
);
$mform->set_data($session);

if ($mform->is_cancelled()) {
    redirect($listurl);
} else if ($data = $mform->get_data()) {
    $saved = $data->id
        ? schedule_manager::update($data)
        : schedule_manager::book($data);

    if ($saved) {
        redirect($listurl, get_string('session_saved', $component), null, notification::NOTIFY_SUCCESS);
    }
    // The form's validation catches a clash first; a 0 here means a concurrent
    // booking took the slot between validation and the locked write.
    redirect($editurl, get_string('session_conflict', $component), null, notification::NOTIFY_ERROR);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'session_edit' : 'session_add', $component));
$mform->display();
echo $OUTPUT->footer();
