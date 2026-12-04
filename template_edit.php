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
 * Create and edit certificate templates for the EducheckoutSMS Platform.
 *
 * The body is authored in a WYSIWYG editor whose file area (system context,
 * itemid = template id) holds embedded images. A new template is inserted
 * first so its id is available to key that file area, then the processed body
 * (with @@PLUGINFILE@@ references) is saved.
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
require_once($CFG->libdir . '/formslib.php');

use local_educheckoutsms_core\certificate\template_manager;
use local_educheckoutsms_core\form\template_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_templates');

$id        = optional_param('id', 0, PARAM_INT);
$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$listurl   = new moodle_url('/local/educheckoutsms_core/templates.php');
$editurl   = new moodle_url('/local/educheckoutsms_core/template_edit.php', ['id' => $id]);
$PAGE->set_url($editurl);

$editoroptions = [
    'subdirs'  => 0,
    'maxfiles' => EDITOR_UNLIMITED_FILES,
    'maxbytes' => $CFG->maxbytes,
    'context'  => $context,
];

if ($id) {
    $template = template_manager::get($id);
    // Guard the shared table: this page edits certificate templates only, so a
    // direct request for another type (e.g. a transcript) must not load or,
    // once saved, have its type rewritten to certificate.
    if (!$template || $template->type !== template_manager::TYPE_CERTIFICATE) {
        redirect($listurl);
    }
} else {
    $template = (object) [
        'id'        => 0,
        'name'      => '',
        'pathway'   => '',
        'isdefault' => 0,
        'enabled'   => 1,
        'bodyhtml'  => '',
        'css'       => '',
    ];
}

// The engine renders the body as HTML unconditionally, so the format is not
// persisted; it is pinned here only for the editor's prepare/postupdate pair.
$template->bodyhtmlformat = FORMAT_HTML;
$template = file_prepare_standard_editor(
    $template,
    'bodyhtml',
    $editoroptions,
    $context,
    $component,
    template_manager::FILEAREA,
    $id ?: null
);

$mform = new template_form($editurl->out(false), ['editoroptions' => $editoroptions]);
$mform->set_data($template);

if ($mform->is_cancelled()) {
    redirect($listurl);
} else if ($data = $mform->get_data()) {
    // Validate the id actually being written (the submitted hidden field), not
    // just the URL id used on load: a tampered submit must never let save()
    // rewrite another type's row (e.g. a transcript) to a certificate.
    $submittedid = (int) ($data->id ?? 0);
    if ($submittedid) {
        $existing = template_manager::get($submittedid);
        if (!$existing || $existing->type !== template_manager::TYPE_CERTIFICATE) {
            redirect($listurl);
        }
    }

    $record = (object) [
        'name'      => $data->name,
        'type'      => template_manager::TYPE_CERTIFICATE,
        'pathway'   => empty($data->pathway) ? null : $data->pathway,
        'isdefault' => !empty($data->isdefault) ? 1 : 0,
        'enabled'   => !empty($data->enabled) ? 1 : 0,
        'css'       => $data->css,
        'bodyhtml'  => '',
    ];

    // A site-wide default is never tied to a single pathway.
    if ($record->isdefault) {
        $record->pathway = null;
    }
    if ($submittedid) {
        $record->id = $submittedid;
    }

    // Insert or update to obtain the id, then process the editor's draft files
    // against that id and persist the resulting body with its image references.
    $savedid = template_manager::save($record);

    $data->id = $savedid;
    $data = file_postupdate_standard_editor(
        $data,
        'bodyhtml',
        $editoroptions,
        $context,
        $component,
        template_manager::FILEAREA,
        $savedid
    );
    $DB->set_field(template_manager::TABLE, 'bodyhtml', $data->bodyhtml, ['id' => $savedid]);

    redirect(
        $listurl,
        get_string('template_saved', $component),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'template_edit' : 'template_add', $component));

// A saved template can be previewed as a sample PDF before it is used. The
// preview reflects the last save, so it opens in a new tab and the note points
// that out.
if ($id) {
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/educheckoutsms_core/template_preview.php', ['id' => $id]),
            get_string('template_preview', $component),
            ['class' => 'btn btn-secondary', 'target' => '_blank']
        )
        . ' ' . html_writer::tag(
            'span',
            get_string('template_preview_note', $component),
            ['class' => 'text-muted ml-2']
        ),
        'mb-3'
    );
}

$mform->display();
echo $OUTPUT->footer();
