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
 * Admissions review queue and per-application decisions for the platform.
 *
 * Lists lodged applications for a reviewer holding manageadmissions, filterable
 * by workflow status, and lets them move a live application through the
 * workflow (under review, offer, accept, reject, waitlist). The applicant's
 * supporting statement and documents are shown so a decision can be made.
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
require_once($CFG->libdir . '/filelib.php');

use local_educheckoutsms_core\admission\application_manager;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_admissions_review');

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/admissions.php');
$PAGE->set_url($pageurl);

// Optional status filter; ignore anything that is not a known status.
$statusfilter = optional_param('status', '', PARAM_ALPHA);
if ($statusfilter !== '' && !in_array($statusfilter, application_manager::ALL_STATUSES, true)) {
    $statusfilter = '';
}
$returnurl = new moodle_url($pageurl, $statusfilter !== '' ? ['status' => $statusfilter] : []);

// Decision action: move an application to a new status. Sesskey guarded, and
// the target is restricted to a reviewer's allowed statuses before it reaches
// the manager, so a crafted request cannot withdraw or regress an application.
$action = optional_param('action', '', PARAM_ALPHA);
$appid  = optional_param('id', 0, PARAM_INT);
$to     = optional_param('to', '', PARAM_ALPHA);
if (
    $action === 'setstatus'
    && $appid
    && in_array($to, application_manager::REVIEWER_TARGET_STATUSES, true)
    && confirm_sesskey()
) {
    if (application_manager::review_transition($appid, $to)) {
        redirect(
            $returnurl,
            get_string('admissions_status_updated', $component),
            null,
            notification::NOTIFY_SUCCESS
        );
    }
    redirect(
        $returnurl,
        get_string('admissions_status_unchanged', $component),
        null,
        notification::NOTIFY_ERROR
    );
}

// Capacity form: set a course's admissions capacity (0 = no cap). Raising it
// promotes waitlisted applicants automatically. The form carries its own
// sesskey; process it before any output so a save can redirect.
$capform = new \local_educheckoutsms_core\admission\form\capacity_form($returnurl);
if ($capdata = $capform->get_data()) {
    application_manager::set_capacity((int) $capdata->courseid, max(0, (int) $capdata->capacity));
    redirect(
        $returnurl,
        get_string('admissions_capacity_saved', $component),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('admissions_review', $component));
echo html_writer::tag('p', get_string('admissions_review_intro', $component));

// Status filter control: all applications, or one workflow status.
$filteroptions = ['' => get_string('admissions_filter_all', $component)];
foreach (application_manager::ALL_STATUSES as $status) {
    $filteroptions[$status] = get_string('application_status_' . $status, $component);
}
$filterselect = new \single_select($pageurl, 'status', $filteroptions, $statusfilter, null);
$filterselect->label = get_string('admissions_filter', $component);
echo $OUTPUT->render($filterselect);

// Course capacity: a summary of places taken against each course's cap, and a
// form to set it. A cap of 0 means unlimited; reaching it waitlists further
// acceptances, and a freed place offers the seat to the next in line.
$capsql = "SELECT DISTINCT a.courseid, c.fullname AS coursename
             FROM {local_educheckoutsms_core_applications} a
        LEFT JOIN {course} c ON c.id = a.courseid
         ORDER BY c.fullname";
$capcourses = $DB->get_records_sql($capsql);
if ($capcourses) {
    echo $OUTPUT->heading(get_string('admissions_capacity_heading', $component), 3);

    $captable = new html_table();
    $captable->attributes['class'] = 'generaltable';
    $captable->head = [
        get_string('admissions_col_course', $component),
        get_string('admissions_capacity_places', $component),
    ];
    foreach ($capcourses as $capcourse) {
        $capname = $capcourse->coursename !== null
            ? format_string($capcourse->coursename, true, ['context' => $context])
            : get_string('application_course_deleted', $component);
        $capacity = application_manager::get_capacity((int) $capcourse->courseid);
        $taken = application_manager::places_taken((int) $capcourse->courseid);
        $places = $capacity > 0
            ? get_string('admissions_capacity_ratio', $component, (object) ['taken' => $taken, 'cap' => $capacity])
            : get_string('admissions_capacity_none', $component, $taken);
        $captable->data[] = [$capname, $places];
    }
    echo html_writer::table($captable);
    $capform->display();
}

$params = [];
$where  = '';
if ($statusfilter !== '') {
    $where = 'WHERE a.status = :status';
    $params['status'] = $statusfilter;
}

// Page the queue so a large backlog stays fully reachable, not silently capped.
$perpage = 50;
$page    = optional_param('page', 0, PARAM_INT);
$total   = $DB->count_records_sql(
    "SELECT COUNT(1) FROM {local_educheckoutsms_core_applications} a $where",
    $params
);

if (!$total) {
    echo $OUTPUT->notification(get_string('admissions_review_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Applicant name fields resolved properly for fullname(); course left-joined so
// an application whose course was deleted still appears in the queue.
$namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
$sql = "SELECT a.*{$namefields}, c.fullname AS coursename
          FROM {local_educheckoutsms_core_applications} a
          JOIN {user} u ON u.id = a.userid
     LEFT JOIN {course} c ON c.id = a.courseid
          $where
      ORDER BY a.timecreated DESC";
$applications = $DB->get_records_sql($sql, $params, $page * $perpage, $perpage);

// Target statuses a reviewer can move an application to (the initial submitted
// state and the applicant-only withdrawn state are not reviewer decisions).
$targetstatuses = application_manager::REVIEWER_TARGET_STATUSES;
$statusmenu = [];
foreach ($targetstatuses as $status) {
    $statusmenu[$status] = get_string('application_status_' . $status, $component);
}

$dateformat = get_string('strftimedate', 'langconfig');
$fs = get_file_storage();

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('admissions_col_applicant', $component),
    get_string('admissions_col_course', $component),
    get_string('admissions_col_status', $component),
    get_string('admissions_col_submitted', $component),
    get_string('admissions_col_message', $component),
    get_string('admissions_col_documents', $component),
    get_string('admissions_col_actions', $component),
];

foreach ($applications as $app) {
    $statuslabel = get_string('application_status_' . $app->status, $component);

    $coursename = $app->coursename !== null
        ? format_string($app->coursename, true, ['context' => $context])
        : get_string('application_course_deleted', $component);

    // Supporting documents as download links behind the pluginfile callback.
    $files = $fs->get_area_files(
        $context->id,
        $component,
        application_manager::FILEAREA,
        $app->id,
        'filename',
        false
    );
    $doclinks = [];
    foreach ($files as $file) {
        $fileurl = moodle_url::make_pluginfile_url(
            $context->id,
            $component,
            application_manager::FILEAREA,
            $app->id,
            $file->get_filepath(),
            $file->get_filename(),
            true
        );
        $doclinks[] = html_writer::link($fileurl, s($file->get_filename()));
    }
    $docscell = $doclinks ? implode(html_writer::empty_tag('br'), $doclinks) : '—';

    // A live application offers the decision menu; a terminal one shows nothing.
    $decision = '—';
    if (in_array($app->status, application_manager::ACTIVE_STATUSES, true)) {
        $select = new \single_select(
            new moodle_url($pageurl, ['action' => 'setstatus', 'id' => $app->id, 'sesskey' => sesskey()]),
            'to',
            $statusmenu,
            in_array($app->status, $targetstatuses, true) ? $app->status : '',
            ['' => get_string('choosedots')]
        );
        $select->label = get_string('admissions_set_status', $component);
        $decision = $OUTPUT->render($select);
    }

    $table->data[] = [
        s(fullname($app)),
        $coursename,
        $statuslabel,
        $app->timesubmitted ? userdate($app->timesubmitted, $dateformat) : '—',
        $app->message !== null && $app->message !== '' ? s(shorten_text($app->message, 160)) : '—',
        $docscell,
        $decision,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, $perpage, $returnurl);
echo $OUTPUT->footer();
