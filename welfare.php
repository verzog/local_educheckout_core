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
 * Welfare profile management for the EducheckoutSMS Platform.
 *
 * Lets an admin holding managewelfare record a learner's emergency contacts and
 * medical, allergy, and dietary needs. Sensitive (special-category) data,
 * kill-switch-gated.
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

use local_educheckoutsms_core\welfare\welfare_manager;
use local_educheckoutsms_core\welfare\form\welfare_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_welfare');

$component = 'local_educheckoutsms_core';
$userid    = optional_param('userid', 0, PARAM_INT);
$pageurl   = new moodle_url('/local/educheckoutsms_core/welfare.php');
$PAGE->set_url($pageurl);

// The welfare kill-switch (CLAUDE.md §8) gates the whole surface.
if (!welfare_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('welfare_manage', $component));
    echo $OUTPUT->notification(get_string('welfare_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$mform = new welfare_form($pageurl);
if ($data = $mform->get_data()) {
    welfare_manager::save((int) $data->userid, $data);
    redirect(
        new moodle_url($pageurl, ['userid' => (int) $data->userid]),
        get_string('welfare_saved', $component),
        null,
        notification::NOTIFY_SUCCESS
    );
} else if ($userid) {
    // Prefill the form for the chosen learner: their existing profile if any,
    // otherwise a blank form already pointed at that learner.
    $record = welfare_manager::get($userid) ?: new stdClass();
    $record->userid = $userid;
    $mform->set_data($record);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('welfare_manage', $component));
echo html_writer::tag('p', get_string('welfare_intro', $component));

$mform->display();

// The learners who already have a welfare profile, each with an edit link.
$profiles = $DB->get_records(welfare_manager::TABLE, null, 'timemodified DESC');

if (!$profiles) {
    echo $OUTPUT->notification(get_string('welfare_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->heading(get_string('welfare_existing', $component), 3);

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('welfare_learner', $component),
    get_string('welfare_col_emergency', $component),
    get_string('welfare_col_updated', $component),
    get_string('welfare_col_actions', $component),
];

foreach ($profiles as $profile) {
    $learner = \core_user::get_user($profile->userid);
    $edit = html_writer::link(
        new moodle_url($pageurl, ['userid' => $profile->userid]),
        get_string('welfare_edit', $component)
    );

    $table->data[] = [
        $learner ? s(fullname($learner)) : get_string('welfare_user_deleted', $component),
        $profile->emergencyname !== null ? s($profile->emergencyname) : '—',
        userdate($profile->timemodified),
        $edit,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
