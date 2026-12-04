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
 * Pathway registry admin page for the EducheckoutSMS Platform core plugin.
 *
 * Lists every known pathway alongside its install, licence, and active
 * status. Read-only: the page reports state, it does not change it.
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

admin_externalpage_setup('local_educheckoutsms_core_registry');

$status = \local_educheckoutsms_core\pathway_registry::get_registry_status();

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('registry_col_pathway', 'local_educheckoutsms_core'),
    get_string('registry_col_component', 'local_educheckoutsms_core'),
    get_string('registry_col_installed', 'local_educheckoutsms_core'),
    get_string('registry_col_licensed', 'local_educheckoutsms_core'),
    get_string('registry_col_status', 'local_educheckoutsms_core'),
];

foreach ($status as $row) {
    // Choose the status badge from the most specific state downwards.
    if ($row['active']) {
        $statuscell = html_writer::span(
            get_string('registry_status_active', 'local_educheckoutsms_core'),
            'badge bg-success text-white'
        );
    } else if ($row['installed']) {
        $statuscell = html_writer::span(
            get_string('registry_status_unlicensed', 'local_educheckoutsms_core'),
            'badge bg-warning text-dark'
        );
    } else {
        $statuscell = html_writer::span(
            get_string('registry_status_missing', 'local_educheckoutsms_core'),
            'badge bg-secondary text-white'
        );
    }

    // Show the component only when the pathway plugin is on disk.
    $component = ($row['component'] !== '')
        ? html_writer::tag('code', s($row['component']))
        : '-';

    $table->data[] = [
        s($row['label']),
        $component,
        $row['installed'] ? get_string('yes') : get_string('no'),
        $row['licensed'] ? get_string('yes') : get_string('no'),
        $statuscell,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('registry_heading', 'local_educheckoutsms_core'));
echo html_writer::tag('p', get_string('registry_intro', 'local_educheckoutsms_core'));
echo html_writer::table($table);
echo $OUTPUT->footer();
