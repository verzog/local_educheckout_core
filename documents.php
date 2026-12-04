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
 * Document vault management for the EducheckoutSMS Platform.
 *
 * Lets an admin holding managewelfare upload and manage a learner's inbound
 * documents (IDs, prior transcripts). Sensitive personal data, kill-switch-gated.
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

use local_educheckoutsms_core\welfare\document_manager;
use local_educheckoutsms_core\welfare\form\document_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_documents');

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/documents.php');
$PAGE->set_url($pageurl);

// The document vault kill-switch (CLAUDE.md §8) gates the whole surface.
if (!document_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('document_vault', $component));
    echo $OUTPUT->notification(get_string('document_disabled', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Delete action: remove a document (file and metadata) behind a confirmation.
$action = optional_param('action', '', PARAM_ALPHA);
$docid  = optional_param('id', 0, PARAM_INT);
if ($action === 'delete' && $docid) {
    $document = document_manager::get($docid);
    if (!$document) {
        redirect($pageurl, get_string('document_not_found', $component), null, notification::NOTIFY_ERROR);
    }

    if (!confirm_sesskey()) {
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('document_vault', $component));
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

$mform = new document_form($pageurl);

// Wire the document filemanager to a draft area before the form is processed, so
// an upload survives a validation redisplay. A new upload has no existing file
// area to seed from (source itemid null).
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
        (int) $data->userid,
        isset($data->doctype) && $data->doctype !== '' ? (string) $data->doctype : null,
        isset($data->description) ? (string) $data->description : null,
        (int) $data->documentfile
    );
    // A store of 0 means no file was actually supplied — report that rather
    // than a false success (the filemanager's required rule is best-effort).
    if ($stored) {
        redirect($pageurl, get_string('document_uploaded', $component), null, notification::NOTIFY_SUCCESS);
    }
    redirect($pageurl, get_string('document_upload_empty', $component), null, notification::NOTIFY_ERROR);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('document_vault', $component));
echo html_writer::tag('p', get_string('document_intro', $component));

$mform->display();

$documents = $DB->get_records(document_manager::TABLE, null, 'timecreated DESC');

if (!$documents) {
    echo $OUTPUT->notification(get_string('document_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->heading(get_string('document_existing', $component), 3);

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('welfare_learner', $component),
    get_string('document_type', $component),
    get_string('document_col_file', $component),
    get_string('document_description', $component),
    get_string('document_col_uploaded', $component),
    get_string('welfare_col_actions', $component),
];

foreach ($documents as $document) {
    $learner = \core_user::get_user($document->userid);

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
        $learner ? s(fullname($learner)) : get_string('welfare_user_deleted', $component),
        $typelabel,
        $filelink,
        $document->description !== null ? s($document->description) : '—',
        userdate($document->timecreated),
        $delete,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
