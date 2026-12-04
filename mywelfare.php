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
 * Learner self-service welfare page for the EducheckoutSMS Platform.
 *
 * Lets a learner maintain their own emergency contacts and medical, allergy,
 * and dietary needs. Gated by the welfare kill-switch and the self-service
 * opt-in.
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

use local_educheckoutsms_core\welfare\welfare_manager;
use local_educheckoutsms_core\welfare\form\welfare_form;
use core\output\notification;

require_login();

// The guest account is shared, so with guest auto-login on it must never be
// treated as a real learner editing "their own" welfare record.
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/mywelfare.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('mywelfare_heading', $component));
$PAGE->set_heading(get_string('mywelfare_heading', $component));

// Both the welfare kill-switch and the self-service opt-in must be on.
if (!welfare_manager::is_enabled() || !welfare_manager::self_service_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('mywelfare_heading', $component));
    echo $OUTPUT->notification(get_string('welfare_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$userid = (int) $USER->id;

// The learner is always the subject here, so hide the learner picker.
$mform = new welfare_form($pageurl, ['showlearner' => false]);
if ($data = $mform->get_data()) {
    welfare_manager::save($userid, $data);
    redirect($pageurl, get_string('welfare_saved', $component), null, notification::NOTIFY_SUCCESS);
} else {
    $record = welfare_manager::get($userid) ?: new stdClass();
    $mform->set_data($record);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mywelfare_heading', $component));
echo html_writer::tag('p', get_string('mywelfare_intro', $component));

$mform->display();

echo $OUTPUT->footer();
