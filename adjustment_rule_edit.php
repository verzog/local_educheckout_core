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
 * Create and edit account-adjustment rules for the EducheckoutSMS Platform.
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
use local_educheckoutsms_core\fee\form\adjustment_rule_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_adjustrules');

$id        = optional_param('id', 0, PARAM_INT);
$component = 'local_educheckoutsms_core';
$listurl   = new moodle_url('/local/educheckoutsms_core/adjustment_rules.php');
$editurl   = new moodle_url('/local/educheckoutsms_core/adjustment_rule_edit.php', ['id' => $id]);
$PAGE->set_url($editurl);

if ($id) {
    $rule = adjustment_rule_manager::get($id);
    if (!$rule) {
        redirect($listurl);
    }
    // The course and pathway elements expect a present value; map NULL (any) to
    // the "none" sentinel each element uses.
    $rule->courseid = $rule->courseid ?? 0;
    $rule->pathway  = $rule->pathway ?? '';
} else {
    $rule = (object) [
        'id'       => 0,
        'type'     => adjustment_rule_manager::TYPE_DISCOUNT,
        'method'   => adjustment_rule_manager::METHOD_PERCENT,
        'pathway'  => '',
        'courseid' => 0,
        'enabled'  => 1,
    ];
}

$mform = new adjustment_rule_form($editurl->out(false));
$mform->set_data($rule);

if ($mform->is_cancelled()) {
    redirect($listurl);
} else if ($data = $mform->get_data()) {
    $record = (object) [
        'name'     => $data->name,
        'type'     => $data->type,
        'method'   => $data->method,
        'value'    => round((float) $data->value, 2),
        'pathway'  => empty($data->pathway) ? null : $data->pathway,
        'courseid' => empty($data->courseid) ? null : (int) $data->courseid,
        'enabled'  => !empty($data->enabled) ? 1 : 0,
    ];
    if (!empty($data->id)) {
        $record->id = (int) $data->id;
    }

    adjustment_rule_manager::save($record);

    redirect(
        $listurl,
        get_string('adjustment_saved', $component),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'adjustment_edit' : 'adjustment_add', $component));
$mform->display();
echo $OUTPUT->footer();
