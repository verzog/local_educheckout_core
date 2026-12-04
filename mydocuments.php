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
 * Learner self-service document page for the EducheckoutSMS Platform.
 *
 * Lets a learner upload and manage their own inbound documents (IDs, prior
 * transcripts). Gated by the document-vault kill-switch and the self-service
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
use local_educheckoutsms_core\welfare\document_manager;
use local_educheckoutsms_core\welfare\form\document_form;
use core\output\notification;

require_login();

// The guest account is shared, so with guest auto-login on it must never be
// treated as a real learner uploading or deleting "their own" documents.
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/mydocuments.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('mydocuments_heading', $component));
$PAGE->set_heading(get_string('mydocuments_heading', $component));

// Both the document-vault kill-switch and the self-service opt-in must be on.
if (!document_manager::is_enabled() || !welfare_manager::self_service_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('mydocuments_heading', $component));
    echo $OUTPUT->notification(get_string('document_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$userid = (int) $USER->id;

// Delete action: a learner may only delete their own document, behind a
// confirmation. Ownership is checked so a guessed id cannot remove another
// learner's file.
$action = optional_param('action', '', PARAM_ALPHA);
$docid  = optional_param('id', 0, PARAM_INT);
if ($action === 'delete' && $docid) {
    $document = document_manager::get($docid);
    if (!$document || (int) $document->userid !== $userid) {
        redirect($pageurl, get_string('document_not_found', $component), null, notification::NOTIFY_ERROR);
    }

    if (!confirm_sesskey()) {
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('mydocuments_heading', $component));
        echo $OUTPUT->confirm(
            get_string('document_delete_confirm', $component, s($document->filename)),
            new moodle_url($pageurl, ['action' => 'delete', 'id' => $docid, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    document_manager::delete($docid);
    redirect($pageurl, get_string('document_deleted', $component), null, notification::NOTIFY_SUCCESS);
}

// The learner is always the owner here, so hide the learner picker.
$mform = new document_form($pageurl, ['showlearner' => false]);

// Wire the document filemanager to a draft area before the form is processed.
$draftitemid = file_get_submitted_draft_itemid('documentfile');
file_prepare_draft_area(
    $draftitemid,
    $context->id,
    $component,
    document_manager::FILEAREA,
    null,
    document_manager::filemanager_options()
);
$mform->set_data(['documentfile' => $draftitemid]);

if ($data = $mform->get_data()) {
    $stored = document_manager::store(
        $userid,
        isset($data->doctype) && $data->doctype !== '' ? (string) $data->doctype : null,
        isset($data->description) ? (string) $data->description : null,
        (int) $data->documentfile
    );
    if ($stored) {
        redirect($pageurl, get_string('document_uploaded', $component), null, notification::NOTIFY_SUCCESS);
    }
    redirect($pageurl, get_string('document_upload_empty', $component), null, notification::NOTIFY_ERROR);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mydocuments_heading', $component));
echo html_writer::tag('p', get_string('mydocuments_intro', $component));

$mform->display();

$documents = document_manager::get_for_user($userid);

if (!$documents) {
    echo $OUTPUT->notification(get_string('mydocuments_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->heading(get_string('document_existing', $component), 3);

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('document_type', $component),
    get_string('document_col_file', $component),
    get_string('document_description', $component),
    get_string('document_col_uploaded', $component),
    get_string('welfare_col_actions', $component),
];

foreach ($documents as $document) {
    $typelabel = ($document->doctype !== null)
        ? get_string('document_type_' . $document->doctype, $component)
        : '—';

    $fileurl = moodle_url::make_pluginfile_url(
        $context->id,
        $component,
        document_manager::FILEAREA,
        $document->id,
        '/',
        $document->filename,
        true
    );
    $filelink = html_writer::link($fileurl, s($document->filename));

    $delete = html_writer::link(
        new moodle_url($pageurl, ['action' => 'delete', 'id' => $document->id]),
        get_string('document_delete', $component)
    );

    $table->data[] = [
        $typelabel,
        $filelink,
        $document->description !== null ? s($document->description) : '—',
        userdate($document->timecreated),
        $delete,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
