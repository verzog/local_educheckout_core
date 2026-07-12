<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Lets a learner apply to enrol in a course (admissions).
 *
 * Presents the apply form, records a submitted application, and sends the
 * learner to their applications list. Gated by the admissions kill-switch; a
 * duplicate live application for the same course is refused by the form.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
// The conditional include is not recognised by moodle.Files.MoodleInternal,
// which only accepts an unconditional config.php require as the first statement;
// it is ignored on the line below since config.php is in fact included before
// any other change in global state.
if (file_exists(__DIR__ . '/../../config.php')) { // phpcs:ignore moodle.Files.MoodleInternal
    require(__DIR__ . '/../../config.php');
} else {
    require(__DIR__ . '/../../../config.php');
}

use local_educheckout_core\admission\application_manager;
use local_educheckout_core\admission\form\apply_form;
use core\output\notification;

require_login();

$component = 'local_educheckout_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckout_core/apply.php');
$listurl   = new moodle_url('/local/educheckout_core/myapplications.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('application_apply_heading', $component));
$PAGE->set_heading(get_string('application_apply_heading', $component));

// With admissions disabled there is nowhere for an application to go, so the
// page refuses rather than lodging one that no reviewer can act on.
if (!application_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('application_apply_heading', $component));
    echo $OUTPUT->notification(get_string('application_unavailable', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$mform = new apply_form($pageurl);

// Wire the documents filemanager to a draft area before the form is processed,
// so an upload survives a validation redisplay. For a new application there is
// no existing file area to seed from (source itemid null).
$draftitemid = file_get_submitted_draft_itemid('documents');
file_prepare_draft_area(
    $draftitemid,
    $context->id,
    $component,
    application_manager::FILEAREA,
    null,
    application_manager::filemanager_options()
);
$mform->set_data(['documents' => $draftitemid]);

if ($mform->is_cancelled()) {
    redirect($listurl);
}

if ($data = $mform->get_data()) {
    // Pathway is left unclaimed (null) at apply time: pathway ownership is
    // detected from a learner's enrolment, and an applicant is not yet enrolled.
    // It is resolved when the application converts to an enrolment, matching the
    // enrolments table's own detect-on-enrolment pattern.
    $applicationid = application_manager::create(
        (int) $USER->id,
        (int) $data->courseid,
        isset($data->message) ? (string) $data->message : null
    );

    // Save any uploaded supporting documents into the application's file area,
    // keyed by the new application id.
    file_save_draft_area_files(
        (int) $data->documents,
        $context->id,
        $component,
        application_manager::FILEAREA,
        $applicationid,
        application_manager::filemanager_options()
    );

    redirect(
        $listurl,
        get_string('application_created', $component),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('application_apply_heading', $component));
echo html_writer::tag('p', get_string('application_apply_intro', $component));

echo html_writer::div(
    html_writer::link($listurl, get_string('application_list_link', $component)),
    'mb-3'
);

$mform->display();

echo $OUTPUT->footer();
