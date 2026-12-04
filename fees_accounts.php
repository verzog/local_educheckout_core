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
 * Student accounts (fee charges) report and actions for the EducheckoutSMS Platform.
 *
 * Lists recent charges with each student's outstanding amount, and lets a fees
 * manager assess a new charge or, per outstanding charge, record an offline
 * payment, waive it, or cancel it. A recorded payment is a fee payment allocated
 * straight to that charge, so paid charges are always backed by an allocation.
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

use local_educheckoutsms_core\fee\charge_manager;
use local_educheckoutsms_core\fee\allocator;
use local_educheckoutsms_core\payment\manager as payment_manager;
use core\output\notification;

admin_externalpage_setup('local_educheckoutsms_core_fees_accounts');

$component = 'local_educheckoutsms_core';
$context   = context_system::instance();
$pageurl   = new moodle_url('/local/educheckoutsms_core/fees_accounts.php');
$PAGE->set_url($pageurl);

// Per-charge action: record an offline payment, waive, or cancel. Sesskey
// guarded; only an outstanding charge can be acted on.
$action   = optional_param('action', '', PARAM_ALPHA);
$chargeid = optional_param('chargeid', 0, PARAM_INT);
if ($chargeid && $action && confirm_sesskey()) {
    $charge = charge_manager::get($chargeid);
    $notice = null;

    if ($charge) {
        // Serialise with the allocator using the same per-student lock, so an
        // offline action cannot race a concurrent fee settlement or a second
        // admin acting on the same charge.
        $lock = allocator::acquire_user_lock((int) $charge->userid);
        if ($lock) {
            try {
                // Re-read under the lock; the status may have changed since.
                $charge = charge_manager::get($chargeid);
                if ($charge && $charge->status === charge_manager::STATUS_OUTSTANDING) {
                    if ($action === 'waive' && charge_manager::waive($chargeid)) {
                        $notice = 'charge_waived';
                    } else if ($action === 'cancel' && charge_manager::cancel($chargeid)) {
                        $notice = 'charge_cancelled';
                    } else if ($action === 'markpaid') {
                        $owing = charge_manager::outstanding_amount($charge);
                        if ($owing > 0) {
                            // Record the offline receipt as a settled fee payment
                            // and apply it to exactly this charge, so it flips to
                            // paid via allocation.
                            $payment = payment_manager::record(
                                (int) $charge->userid,
                                $owing,
                                $charge->pathway,
                                null,
                                payment_manager::STATUS_PAID,
                                payment_manager::PURPOSE_FEE
                            );
                            allocator::allocate_to_charge((int) $payment->id, $chargeid, $owing);
                        }
                        $notice = 'charge_marked_paid';
                    }
                }
            } finally {
                $lock->release();
            }
        }
    }

    if ($notice) {
        redirect(
            $pageurl,
            get_string($notice, $component),
            null,
            notification::NOTIFY_SUCCESS
        );
    }
    redirect($pageurl);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('fees_accounts', $component));
echo html_writer::tag('p', get_string('fees_accounts_intro', $component));

echo $OUTPUT->single_button(
    new moodle_url('/local/educheckoutsms_core/charge_edit.php'),
    get_string('charge_assess', $component),
    'get'
);

// Recent charges across all students, with the holder's name resolved properly.
$namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
$sql = "SELECT c.*{$namefields}
          FROM {local_educheckoutsms_core_charges} c
          JOIN {user} u ON u.id = c.userid
      ORDER BY c.timecreated DESC";
$charges = $DB->get_records_sql($sql, [], 0, 100);

if (!$charges) {
    echo $OUTPUT->notification(get_string('fees_accounts_none', $component), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('charge_col_user', $component),
    get_string('charge_col_description', $component),
    get_string('charge_col_amount', $component),
    get_string('charge_col_outstanding', $component),
    get_string('charge_col_status', $component),
    get_string('charge_col_duedate', $component),
    get_string('charge_col_actions', $component),
];

$dateformat = get_string('strftimedate', 'langconfig');

foreach ($charges as $charge) {
    $statuskey = 'charge_status_' . $charge->status;
    $status = get_string_manager()->string_exists($statuskey, $component)
        ? get_string($statuskey, $component)
        : s($charge->status);

    $actions = '';
    if ($charge->status === charge_manager::STATUS_OUTSTANDING) {
        foreach (['markpaid', 'waive', 'cancel'] as $act) {
            $actions .= $OUTPUT->single_button(
                new moodle_url($pageurl, [
                    'chargeid' => $charge->id,
                    'action'   => $act,
                    'sesskey'  => sesskey(),
                ]),
                get_string('charge_action_' . $act, $component),
                'post'
            );
        }
    }

    $studentcell = html_writer::link(
        new moodle_url('/local/educheckoutsms_core/fee_statement.php', ['userid' => $charge->userid]),
        s(fullname($charge)),
        ['title' => get_string('statement_download', $component)]
    );

    $table->data[] = [
        $studentcell,
        s((string) ($charge->description ?? '')),
        format_float((float) $charge->amount, 2),
        format_float(charge_manager::outstanding_amount($charge), 2),
        $status,
        $charge->duedate ? userdate($charge->duedate, $dateformat) : '—',
        $actions,
    ];
}

echo html_writer::table($table);
echo html_writer::tag('p', get_string('fees_accounts_recent_note', $component));
echo $OUTPUT->footer();
