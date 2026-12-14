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
 * Fee structures management page for the EducheckoutSMS Platform.
 *
 * Lists the fee-assessment rules and offers add, edit, and delete. Deleting a
 * structure never affects charges it has already assessed — those stay on the
 * students' accounts.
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

use local_educheckoutsms_core\fee\fee_structure_manager;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_feestructures');

$component = 'local_educheckoutsms_core';
$pageurl   = new moodle_url('/local/educheckoutsms_core/fee_structures.php');
$PAGE->set_url($pageurl);

// Delete action: confirmation first, then a sesskey-checked delete.
$delete  = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
if ($delete) {
    $structure = fee_structure_manager::get($delete);
    if (!$structure) {
        redirect($pageurl);
    }

    if ($confirm && data_submitted() && confirm_sesskey()) {
        fee_structure_manager::delete($delete);
        redirect(
            $pageurl,
            get_string('feestructure_deleted', $component),
            null,
            notification::NOTIFY_SUCCESS
        );
    }

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('feestructure_delete_confirm', $component, s($structure->name)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

// Resolve a pathway machine name to its display label, or the "any" label.
$pathwaylabel = function (?string $pathway) use ($component): string {
    if (empty($pathway)) {
        return get_string('feestructure_pathway_any', $component);
    }
    $key = 'pathway_' . $pathway;
    return get_string_manager()->string_exists($key, $component)
        ? get_string($key, $component)
        : $pathway;
};

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('feestructures', $component));
echo html_writer::tag('p', get_string('feestructures_intro', $component));

echo $OUTPUT->single_button(
    new moodle_url('/local/educheckoutsms_core/fee_structure_edit.php'),
    get_string('feestructure_add', $component),
    'get'
);

$structures = fee_structure_manager::get_all();
if (!$structures) {
    echo $OUTPUT->notification(get_string('feestructures_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$yes = get_string('yes');
$no  = get_string('no');
$anycourse = get_string('feestructure_course_any', $component);

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('feestructure_col_name', $component),
    get_string('feestructure_col_amount', $component),
    get_string('feestructure_col_applyon', $component),
    get_string('feestructure_col_pathway', $component),
    get_string('feestructure_col_course', $component),
    get_string('feestructure_col_enabled', $component),
    get_string('feestructure_col_actions', $component),
];

// Preload the referenced course shortnames in one query, so the table does not
// run a query per row. A course can be deleted after a structure is created, so
// a missing id falls back to the raw id below.
$coursemap = [];
foreach ($structures as $structure) {
    if (!empty($structure->courseid)) {
        $coursemap[(int) $structure->courseid] = true;
    }
}
$courseshortnames = $coursemap
    ? $DB->get_records_list('course', 'id', array_keys($coursemap), '', 'id, shortname')
    : [];

foreach ($structures as $structure) {
    $applyonkey = 'feestructure_applyon_' . $structure->applyon;
    $applyon = get_string_manager()->string_exists($applyonkey, $component)
        ? get_string($applyonkey, $component)
        : s($structure->applyon);

    $coursename = $anycourse;
    if (!empty($structure->courseid)) {
        $coursename = isset($courseshortnames[$structure->courseid])
            ? s($courseshortnames[$structure->courseid]->shortname)
            : (string) $structure->courseid;
    }

    $editurl = new moodle_url('/local/educheckoutsms_core/fee_structure_edit.php', ['id' => $structure->id]);
    $delurl  = new moodle_url($pageurl, ['delete' => $structure->id]);
    $actions = $OUTPUT->action_icon($editurl, new pix_icon('t/edit', get_string('edit')))
        . ' ' . $OUTPUT->action_icon($delurl, new pix_icon('t/delete', get_string('delete')));

    $table->data[] = [
        s($structure->name),
        format_float((float) $structure->amount, 2),
        $applyon,
        s($pathwaylabel($structure->pathway)),
        $coursename,
        $structure->enabled ? $yes : $no,
        $actions,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
