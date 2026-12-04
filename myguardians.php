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
 * A learner's view of who may follow them in the EducheckoutSMS Platform.
 *
 * Lists the guardians linked to the logged-in learner and lets the learner
 * revoke any of them behind a confirmation step. A learner sees and revokes
 * only their own guardians. Gated by the guardian kill-switch.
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

use local_educheckoutsms_core\guardian\guardian_manager;
use core\output\notification;

require_login();

// A shared guest session must never manage a real learner's guardian links.
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/myguardians.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('myguardians_heading', $component));
$PAGE->set_heading(get_string('myguardians_heading', $component));

$userid = (int) $USER->id;

// With the portal disabled a learner cannot manage guardians.
if (!guardian_manager::is_enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('myguardians_heading', $component));
    echo $OUTPUT->notification(get_string('guardian_portal_unavailable', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Revoke action: scoped to this learner's own links. A first click without a
// sesskey shows a confirmation page.
$action = optional_param('action', '', PARAM_ALPHA);
$id     = optional_param('id', 0, PARAM_INT);

// Approve a pending guardian request. Not destructive, so a sesskey guards it
// without a separate confirmation page.
if ($action === 'approve' && $id && confirm_sesskey()) {
    $link = guardian_manager::get($id);
    if ($link && (int) $link->learnerid === $userid) {
        guardian_manager::grant_consent($id, $userid);
        redirect($pageurl, get_string('myguardians_approved', $component), null, notification::NOTIFY_SUCCESS);
    }
    redirect($pageurl, get_string('guardian_link_not_found', $component), null, notification::NOTIFY_ERROR);
}

if ($action === 'revoke' && $id) {
    $link = guardian_manager::get($id);
    if (!$link || (int) $link->learnerid !== $userid) {
        redirect($pageurl, get_string('guardian_link_not_found', $component), null, notification::NOTIFY_ERROR);
    }

    if (!confirm_sesskey()) {
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('myguardians_heading', $component));
        echo $OUTPUT->confirm(
            get_string('myguardians_revoke_confirm', $component),
            new moodle_url($pageurl, ['action' => 'revoke', 'id' => $id, 'sesskey' => sesskey()]),
            $pageurl
        );
        echo $OUTPUT->footer();
        exit;
    }

    if (guardian_manager::revoke_for_learner($id, $userid)) {
        redirect($pageurl, get_string('myguardians_revoked', $component), null, notification::NOTIFY_SUCCESS);
    }
    redirect($pageurl, get_string('guardian_link_not_found', $component), null, notification::NOTIFY_ERROR);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('myguardians_heading', $component));
echo html_writer::tag('p', get_string('myguardians_intro', $component));

$links = guardian_manager::get_guardians($userid);

if (!$links) {
    echo $OUTPUT->notification(get_string('myguardians_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('guardian_guardian', $component),
    get_string('guardian_relationship', $component),
    get_string('myguardians_col_status', $component),
    get_string('guardian_col_actions', $component),
];

foreach ($links as $link) {
    // Resolve the guardian's name defensively: the account may have been
    // deleted after the link was created.
    $guardian = \core_user::get_user((int) $link->guardianid);
    $name = $guardian ? fullname($guardian) : get_string('guardian_user_deleted', $component);

    // Map the stored relationship to its label, defaulting to "not specified".
    $relkey = $link->relationship ? 'guardian_relationship_' . $link->relationship : '';
    $relationship = ($relkey && get_string_manager()->string_exists($relkey, $component))
        ? get_string($relkey, $component)
        : get_string('guardian_relationship_unspecified', $component);

    $pending = $link->consentstatus === guardian_manager::CONSENT_PENDING;
    $status = $pending
        ? get_string('myguardians_status_pending', $component)
        : get_string('myguardians_status_active', $component);

    // A pending request can be approved or declined; an active guardian removed.
    $actions = [];
    if ($pending) {
        $actions[] = html_writer::link(
            new moodle_url($pageurl, ['action' => 'approve', 'id' => $link->id, 'sesskey' => sesskey()]),
            get_string('myguardians_approve', $component)
        );
        $actions[] = html_writer::link(
            new moodle_url($pageurl, ['action' => 'revoke', 'id' => $link->id]),
            get_string('myguardians_decline', $component)
        );
    } else {
        $actions[] = html_writer::link(
            new moodle_url($pageurl, ['action' => 'revoke', 'id' => $link->id]),
            get_string('myguardians_revoke', $component)
        );
    }

    $table->data[] = [
        s($name),
        s($relationship),
        s($status),
        implode(' | ', $actions),
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
