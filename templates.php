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
 * Certificate template management page for the EducheckoutSMS Platform.
 *
 * Lists the certificate layout templates and offers add, edit, and delete.
 * Deleting a template never affects certificates already issued — their PDFs
 * are stored documents — so only future certificates change.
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

use local_educheckoutsms_core\certificate\template_manager;
use local_educheckoutsms_core\pathway_registry;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_templates');

$component = 'local_educheckoutsms_core';
$pageurl   = new moodle_url('/local/educheckoutsms_core/templates.php');
$PAGE->set_url($pageurl);

// Delete action: confirmation first, then a sesskey-checked delete.
$delete  = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
if ($delete) {
    $template = template_manager::get($delete);
    // This page manages certificate templates only; never delete another type
    // (e.g. a transcript) from the shared table via a hand-built delete URL.
    if (!$template || $template->type !== template_manager::TYPE_CERTIFICATE) {
        redirect($pageurl);
    }

    if ($confirm && data_submitted() && confirm_sesskey()) {
        template_manager::delete($delete);
        redirect(
            $pageurl,
            get_string('template_deleted', $component),
            null,
            notification::NOTIFY_SUCCESS
        );
    }

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('template_delete_confirm', $component, s($template->name)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

// Resolve a pathway machine name to its display label, or the site-wide label.
$pathwaylabel = function (?string $pathway) use ($component): string {
    if (empty($pathway)) {
        return get_string('template_pathway_any', $component);
    }
    $labelkey = 'pathway_' . $pathway;
    return get_string_manager()->string_exists($labelkey, $component)
        ? get_string($labelkey, $component)
        : $pathway;
};

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managetemplates', $component));
echo html_writer::tag('p', get_string('template_intro', $component));

echo $OUTPUT->single_button(
    new moodle_url('/local/educheckoutsms_core/template_edit.php'),
    get_string('template_add', $component),
    'get'
);

$templates = template_manager::get_all(template_manager::TYPE_CERTIFICATE);
if (!$templates) {
    echo $OUTPUT->notification(get_string('template_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$yes = get_string('yes');
$no  = get_string('no');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('template_col_name', $component),
    get_string('template_col_pathway', $component),
    get_string('template_col_default', $component),
    get_string('template_col_enabled', $component),
    get_string('template_col_actions', $component),
];

foreach ($templates as $template) {
    $editurl    = new moodle_url('/local/educheckoutsms_core/template_edit.php', ['id' => $template->id]);
    $delurl     = new moodle_url($pageurl, ['delete' => $template->id]);
    $previewurl = new moodle_url('/local/educheckoutsms_core/template_preview.php', ['id' => $template->id]);

    // Preview opens the sample-data PDF in a new tab so the list stays put.
    $actions = $OUTPUT->action_icon(
        $previewurl,
        new pix_icon('t/preview', get_string('preview')),
        null,
        ['target' => '_blank']
    )
        . ' ' . $OUTPUT->action_icon($editurl, new pix_icon('t/edit', get_string('edit')))
        . ' ' . $OUTPUT->action_icon($delurl, new pix_icon('t/delete', get_string('delete')));

    $table->data[] = [
        s($template->name),
        s($pathwaylabel($template->pathway)),
        $template->isdefault ? $yes : $no,
        $template->enabled ? $yes : $no,
        $actions,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
