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
 * EducheckoutSMS Platform admin dashboard.
 *
 * Read-only summary of platform enrolment activity and billing tier, sourced
 * from the config_plugins values the nightly count_enrolments task writes. It
 * displays state; it never changes it.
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

admin_externalpage_setup('local_educheckoutsms_core_dashboard');

$component = 'local_educheckoutsms_core';

// All figures come from config_plugins; each defaults sensibly when the nightly
// task has not run yet, so the page is safe on a fresh install.
$count        = (int) get_config($component, 'active_enrolment_count');
$currenttier  = get_config($component, 'current_tier') ?: \local_educheckoutsms_core\base_provider::TIER_COMMUNITY;
$licensedtier = get_config($component, 'licensed_tier') ?: \local_educheckoutsms_core\base_provider::TIER_COMMUNITY;
$overage      = (int) get_config($component, 'tier_overage');
$gracestart   = (int) get_config($component, 'grace_period_start');
$graceexpired = (int) get_config($component, 'grace_period_expired');
$lastcount    = (int) get_config($component, 'last_count_time');
$breakdownjson = get_config($component, 'last_count_by_pathway');

// Derive the billing status line from the overage and grace flags.
if (!$overage) {
    $statustext = get_string('dashboard_status_ok', $component);
} else if ($graceexpired) {
    $statustext = get_string('dashboard_status_grace_expired', $component);
} else {
    // Days left in the 30-day grace window, mirroring the task's own maths.
    $graceseconds = \local_educheckoutsms_core\task\count_enrolments::GRACE_SECONDS;
    $remaining = (int) ceil(($graceseconds - (time() - $gracestart)) / DAYSECS);
    $statustext = get_string('dashboard_status_grace', $component, max(0, $remaining));
}

$summary = new html_table();
$summary->attributes['class'] = 'generaltable';
$summary->data = [
    [get_string('enrolment_count', $component), $count],
    [get_string('enrolment_tier', $component), \local_educheckoutsms_core\base_provider::get_tier_label($currenttier)],
    [get_string('dashboard_licensed_tier', $component), \local_educheckoutsms_core\base_provider::get_tier_label($licensedtier)],
    [get_string('registry_col_status', $component), $statustext],
    [
        get_string('dashboard_last_count', $component),
        $lastcount ? userdate($lastcount) : get_string('dashboard_never', $component),
    ],
];

// Per-pathway breakdown, if the task has recorded one.
$breakdown = $breakdownjson ? json_decode($breakdownjson, true) : [];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard_heading', $component));
echo html_writer::tag('p', get_string('dashboard_intro', $component));

if (!$lastcount) {
    echo $OUTPUT->notification(get_string('dashboard_never_run', $component), 'info');
}

echo html_writer::table($summary);

echo $OUTPUT->heading(get_string('dashboard_breakdown_heading', $component), 3);

if (!empty($breakdown)) {
    $btable = new html_table();
    $btable->attributes['class'] = 'generaltable';
    $btable->head = [
        get_string('registry_col_pathway', $component),
        get_string('enrolment_count', $component),
    ];

    foreach ($breakdown as $name => $pathwaycount) {
        $label = get_string_manager()->string_exists('pathway_' . $name, $component)
            ? get_string('pathway_' . $name, $component)
            : $name;
        // A negative count is the task's sentinel for "could not be counted".
        $value = ($pathwaycount < 0) ? '—' : (int) $pathwaycount;
        $btable->data[] = [s($label), $value];
    }

    echo html_writer::table($btable);
} else {
    echo html_writer::tag('p', get_string('dashboard_no_breakdown', $component));
}

echo $OUTPUT->footer();
