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
 * Guardian-to-learner link management for the EducheckoutSMS Platform.
 *
 * Lets an admin holding manageguardians link a guardian user to the learners
 * they may follow, and remove a link. The guardian-facing portal (later) reads
 * these links to decide whose fees, applications, and results a guardian sees.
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

use local_educheckoutsms_core\guardian\guardian_manager;
use local_educheckoutsms_core\guardian\form\guardian_form;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_guardians');

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/guardians.php');
$PAGE->set_url($pageurl);

// Remove action: unlink a guardian from a learner, behind a confirmation step.
$action = optional_param('action', '', PARAM_ALPHA);
$linkid = optional_param('id', 0, PARAM_INT);
if ($action === 'unlink' && $linkid) {
    $link = guardian_manager::get($linkid);
    if (!$link) {
        redirect($pageurl, get_string('guardian_link_not_found', $component), null, notification::NOTIFY_ERROR);
    }

    if (!confirm_sesskey()) {
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('guardians', $component));
        echo $OUTPUT->confirm(
            get_string('guardian_unlink_confirm', $component),
            new moodle_url($pageurl, ['action' => 'unlink', 'id' => $linkid, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    guardian_manager::unlink($linkid);
    redirect($pageurl, get_string('guardian_unlinked', $component), null, notification::NOTIFY_SUCCESS);
}

$mform = new guardian_form($pageurl);
if ($data = $mform->get_data()) {
    guardian_manager::link(
        (int) $data->guardianid,
        (int) $data->learnerid,
        isset($data->relationship) ? (string) $data->relationship : null
    );
    redirect($pageurl, get_string('guardian_linked', $component), null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('guardians', $component));
echo html_writer::tag('p', get_string('guardians_intro', $component));

$mform->display();

$links = guardian_manager::get_all();

if (!$links) {
    echo $OUTPUT->notification(get_string('guardians_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('guardian_guardian', $component),
    get_string('guardian_learner', $component),
    get_string('guardian_relationship', $component),
    get_string('myguardians_col_status', $component),
    get_string('guardian_col_actions', $component),
];

foreach ($links as $link) {
    $guardian = \core_user::get_user($link->guardianid);
    $learner  = \core_user::get_user($link->learnerid);

    $relationshipkey = 'guardian_relationship_' . $link->relationship;
    $relationship = ($link->relationship && get_string_manager()->string_exists($relationshipkey, $component))
        ? get_string($relationshipkey, $component)
        : '—';

    $status = $link->consentstatus === \local_educheckoutsms_core\guardian\guardian_manager::CONSENT_PENDING
        ? get_string('myguardians_status_pending', $component)
        : get_string('myguardians_status_active', $component);

    $remove = html_writer::link(
        new moodle_url($pageurl, ['action' => 'unlink', 'id' => $link->id]),
        get_string('guardian_unlink', $component)
    );

    $table->data[] = [
        $guardian ? s(fullname($guardian)) : get_string('guardian_user_deleted', $component),
        $learner ? s(fullname($learner)) : get_string('guardian_user_deleted', $component),
        $relationship,
        s($status),
        $remove,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
