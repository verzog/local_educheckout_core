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
 * Account-adjustment rules management page for the EducheckoutSMS Platform.
 *
 * Lists the discount, scholarship, and fine rules and offers add, edit, and
 * delete. Deleting a rule never affects adjustments it has already applied —
 * those stay on the students' accounts.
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

use local_educheckoutsms_core\fee\adjustment_rule_manager;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_adjustrules');

$component = 'local_educheckoutsms_core';
$pageurl   = new moodle_url('/local/educheckoutsms_core/adjustment_rules.php');
$PAGE->set_url($pageurl);

// Delete action: confirmation first, then a sesskey-checked delete.
$delete  = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
if ($delete) {
    $rule = adjustment_rule_manager::get($delete);
    if (!$rule) {
        redirect($pageurl);
    }

    if ($confirm && data_submitted() && confirm_sesskey()) {
        adjustment_rule_manager::delete($delete);
        redirect(
            $pageurl,
            get_string('adjustment_deleted', $component),
            null,
            notification::NOTIFY_SUCCESS
        );
    }

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('adjustment_delete_confirm', $component, s($rule->name)),
        new moodle_url($pageurl, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

// Resolve a pathway machine name to its display label, or the "any" label.
$pathwaylabel = function (?string $pathway) use ($component): string {
    if (empty($pathway)) {
        return get_string('adjustment_pathway_any', $component);
    }
    $key = 'pathway_' . $pathway;
    return get_string_manager()->string_exists($key, $component)
        ? get_string($key, $component)
        : $pathway;
};

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('adjustment_rules', $component));
echo html_writer::tag('p', get_string('adjustment_rules_intro', $component));

echo $OUTPUT->single_button(
    new moodle_url('/local/educheckoutsms_core/adjustment_rule_edit.php'),
    get_string('adjustment_add', $component),
    'get'
);

$rules = adjustment_rule_manager::get_all();
if (!$rules) {
    echo $OUTPUT->notification(get_string('adjustment_rules_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$yes = get_string('yes');
$no  = get_string('no');
$anycourse = get_string('adjustment_course_any', $component);

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('adjustment_col_name', $component),
    get_string('adjustment_col_type', $component),
    get_string('adjustment_col_value', $component),
    get_string('adjustment_col_pathway', $component),
    get_string('adjustment_col_course', $component),
    get_string('adjustment_col_enabled', $component),
    get_string('adjustment_col_actions', $component),
];

// Preload the referenced course shortnames in one query, so the table does not
// run a query per row. A course can be deleted after a rule is created, so a
// missing id falls back to the raw id below.
$coursemap = [];
foreach ($rules as $rule) {
    if (!empty($rule->courseid)) {
        $coursemap[(int) $rule->courseid] = true;
    }
}
$courseshortnames = $coursemap
    ? $DB->get_records_list('course', 'id', array_keys($coursemap), '', 'id, shortname')
    : [];

foreach ($rules as $rule) {
    $typekey = 'adjustment_type_' . $rule->type;
    $type = get_string_manager()->string_exists($typekey, $component)
        ? get_string($typekey, $component)
        : s($rule->type);

    // Percentage rules show a % suffix; fixed rules show a plain amount.
    $value = $rule->method === adjustment_rule_manager::METHOD_PERCENT
        ? format_float((float) $rule->value, 2) . '%'
        : format_float((float) $rule->value, 2);

    $coursename = $anycourse;
    if (!empty($rule->courseid)) {
        $coursename = isset($courseshortnames[$rule->courseid])
            ? s($courseshortnames[$rule->courseid]->shortname)
            : (string) $rule->courseid;
    }

    $editurl = new moodle_url('/local/educheckoutsms_core/adjustment_rule_edit.php', ['id' => $rule->id]);
    $delurl  = new moodle_url($pageurl, ['delete' => $rule->id]);
    $actions = $OUTPUT->action_icon($editurl, new pix_icon('t/edit', get_string('edit')))
        . ' ' . $OUTPUT->action_icon($delurl, new pix_icon('t/delete', get_string('delete')));

    $table->data[] = [
        s($rule->name),
        $type,
        $value,
        s($pathwaylabel($rule->pathway)),
        $coursename,
        $rule->enabled ? $yes : $no,
        $actions,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
