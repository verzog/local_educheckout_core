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
 * Create and edit fee structures for the EducheckoutSMS Platform.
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
use local_educheckoutsms_core\fee\form\fee_structure_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_feestructures');

$id        = optional_param('id', 0, PARAM_INT);
$component = 'local_educheckoutsms_core';
$listurl   = new moodle_url('/local/educheckoutsms_core/fee_structures.php');
$editurl   = new moodle_url('/local/educheckoutsms_core/fee_structure_edit.php', ['id' => $id]);
$PAGE->set_url($editurl);

if ($id) {
    $structure = fee_structure_manager::get($id);
    if (!$structure) {
        redirect($listurl);
    }
    // The course and pathway elements expect a present value; map NULL (any) to
    // the "none" sentinel each element uses. A NULL duedays (no due date) maps
    // to a blank field, kept distinct from a stored 0 (due immediately).
    $structure->courseid = $structure->courseid ?? 0;
    $structure->pathway  = $structure->pathway ?? '';
    $structure->duedays  = $structure->duedays ?? '';
} else {
    $structure = (object) [
        'id'      => 0,
        'applyon' => fee_structure_manager::APPLYON_MANUAL,
        'pathway' => '',
        'courseid' => 0,
        'enabled' => 1,
    ];
}

$mform = new fee_structure_form($editurl->out(false));
$mform->set_data($structure);

if ($mform->is_cancelled()) {
    redirect($listurl);
} else if ($data = $mform->get_data()) {
    $record = (object) [
        'name'        => $data->name,
        'amount'      => round((float) $data->amount, 2),
        'description' => empty($data->description) ? null : $data->description,
        'applyon'     => $data->applyon,
        'pathway'     => empty($data->pathway) ? null : $data->pathway,
        'courseid'    => empty($data->courseid) ? null : (int) $data->courseid,
        // A blank due-days field means no due date; a submitted 0 is preserved
        // (the fee is due immediately), so blank and 0 are not conflated.
        'duedays'     => (!isset($data->duedays) || trim((string) $data->duedays) === '')
            ? null
            : (int) $data->duedays,
        'enabled'     => !empty($data->enabled) ? 1 : 0,
    ];
    if (!empty($data->id)) {
        $record->id = (int) $data->id;
    }

    fee_structure_manager::save($record);

    redirect(
        $listurl,
        get_string('feestructure_saved', $component),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'feestructure_edit' : 'feestructure_add', $component));
$mform->display();
echo $OUTPUT->footer();
