<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Licence and tier management page for the EduCheckout Platform.
 *
 * Sets the site's licensed billing tier and grants or revokes per-pathway
 * activation licences. All writes go through licence_manager; this page is
 * thin UI over it. A later PR will let admins purchase a tier through Stripe;
 * this page remains the manual path for offline sales, complimentary grants,
 * and revocation.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
// The conditional include is not recognised by moodle.Files.MoodleInternal,
// which only accepts an unconditional config.php require as the first statement;
// it is ignored on the line below since config.php is in fact included before
// any other change in global state.
if (file_exists(__DIR__ . '/../../config.php')) { // phpcs:ignore moodle.Files.MoodleInternal
    require(__DIR__ . '/../../config.php');
} else {
    require(__DIR__ . '/../../../config.php');
}
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/formslib.php');

use local_educheckout_core\base_provider;
use local_educheckout_core\licence_manager;
use local_educheckout_core\pathway_registry;
use local_educheckout_core\form\licence_tier_form;

admin_externalpage_setup('local_educheckout_core_licensing');

$component = 'local_educheckout_core';
$pageurl   = new moodle_url('/local/educheckout_core/licensing.php');

$action  = optional_param('action', '', PARAM_ALPHA);
$pathway = optional_param('pathway', '', PARAM_ALPHANUMEXT);

// Grant a pathway licence (sesskey-checked; granting is not destructive).
if ($action === 'license' && confirm_sesskey()) {
    licence_manager::license_pathway($pathway);
    redirect(
        $pageurl,
        get_string('licence_pathway_granted', $component, s($pathway)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Revoke a pathway licence: confirm first, then a sesskey-checked write.
if ($action === 'revoke') {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        licence_manager::revoke_pathway($pathway);
        redirect(
            $pageurl,
            get_string('licence_pathway_revoked', $component, s($pathway)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('licence_revoke_confirm', $component, s($pathway)),
        new moodle_url($pageurl, [
            'action'  => 'revoke',
            'pathway' => $pathway,
            'confirm' => 1,
            'sesskey' => sesskey(),
        ]),
        $pageurl
    );
    echo $OUTPUT->footer();
    exit;
}

// Tier form (moodleform carries its own sesskey).
$tierform = new licence_tier_form($pageurl->out(false), ['currenttier' => licence_manager::get_tier()]);
if ($data = $tierform->get_data()) {
    licence_manager::set_tier($data->tier);
    redirect(
        $pageurl,
        get_string('licence_tier_updated', $component),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('licence_heading', $component));

// Tier section.
echo $OUTPUT->heading(get_string('licence_tier_heading', $component), 3);
echo html_writer::tag(
    'p',
    get_string('licence_tier_intro', $component, base_provider::get_tier_label(licence_manager::get_tier()))
);
$tierform->display();

// Pathway section.
echo $OUTPUT->heading(get_string('licence_pathway_heading', $component), 3);
echo html_writer::tag('p', get_string('licence_pathway_intro', $component));

$yes = get_string('yes');
$no  = get_string('no');

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('licence_col_pathway', $component),
    get_string('licence_col_installed', $component),
    get_string('licence_col_licensed', $component),
    get_string('licence_col_action', $component),
];

foreach (pathway_registry::get_registry_status() as $row) {
    $islicensed = licence_manager::is_pathway_licensed($row['name']);

    if ($islicensed) {
        $actionbutton = $OUTPUT->single_button(
            new moodle_url($pageurl, ['action' => 'revoke', 'pathway' => $row['name']]),
            get_string('licence_button_revoke', $component),
            'get'
        );
    } else {
        $actionbutton = $OUTPUT->single_button(
            new moodle_url($pageurl, ['action' => 'license', 'pathway' => $row['name']]),
            get_string('licence_button_grant', $component),
            'post'
        );
    }

    $table->data[] = [
        s($row['label']),
        $row['installed'] ? $yes : $no,
        $islicensed ? $yes : $no,
        $actionbutton,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
