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
 * Alerts guardians when a linked learner has overdue fees.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\guardian;

use local_educheckout_core\fee\charge_manager;
use local_educheckout_core\messenger;

/**
 * Sends a linked learner's guardians a one-off alert when the learner falls
 * into fee arrears, and records what has been sent so it never repeats.
 *
 * Driven by the notify_guardian_arrears scheduled task. For each overdue
 * charge, a guardian is alerted at most once (tracked in the guardianalerts
 * table keyed by guardian + charge), so a daily run only emails when a new
 * charge has gone overdue — not every tick. Each guardian receives a single
 * digest per learner naming the outstanding balance and a portal deep-link,
 * rather than one message per charge. Gated by the fees kill-switch, the
 * guardian portal switch, the guardian-alerts switch, and — inside the
 * messenger — the communication kill-switch.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class arrears_notifier {
    /** The alert-log table used for once-per-charge idempotency. */
    const TABLE = 'local_educheckout_core_guardianalerts';

    /** Maximum overdue charges to process per run, so a backlog cannot starve cron. */
    const BATCH = 200;

    /**
     * Whether guardian arrears alerts should run.
     *
     * Requires fees, the guardian portal, and guardian alerts all to be on. The
     * messenger's own communication kill-switch is enforced per send.
     *
     * @return bool True when arrears alerts are enabled.
     */
    public static function is_enabled(): bool {
        return charge_manager::is_enabled()
            && guardian_manager::is_enabled()
            && (string) get_config('local_educheckout_core', 'guardian_alerts_enabled') === '1';
    }

    /**
     * Alerts guardians of any newly-overdue charges for their linked learners.
     *
     * Idempotent: a guardian is alerted once per overdue charge. A send failure
     * (e.g. messaging disabled) leaves the charge unrecorded so a later run can
     * retry it. Returns the number of guardian alerts sent this run.
     *
     * @param  int $limit The maximum number of overdue charges to consider.
     * @return int         The number of alerts sent.
     */
    public static function run(int $limit = self::BATCH): int {
        global $DB;

        if (!self::is_enabled()) {
            return 0;
        }

        $overdue = charge_manager::get_overdue($limit);
        if (!$overdue) {
            return 0;
        }

        // Group the overdue charges by learner so each learner's guardians get
        // one digest rather than a message per charge.
        $bylearner = [];
        foreach ($overdue as $charge) {
            $bylearner[(int) $charge->userid][] = $charge;
        }

        $sent = 0;
        foreach ($bylearner as $learnerid => $charges) {
            $guardians = guardian_manager::get_guardian_users($learnerid);
            if (!$guardians) {
                continue;
            }

            foreach ($guardians as $guardian) {
                // The charges this guardian has not yet been alerted about.
                $fresh = [];
                foreach ($charges as $charge) {
                    $alerted = $DB->record_exists(self::TABLE, [
                        'guardianid' => $guardian->id,
                        'chargeid'   => $charge->id,
                    ]);
                    if (!$alerted) {
                        $fresh[] = (int) $charge->id;
                    }
                }
                if (!$fresh) {
                    continue;
                }

                if (self::notify($guardian, $learnerid)) {
                    foreach ($fresh as $chargeid) {
                        self::record((int) $guardian->id, $learnerid, $chargeid);
                    }
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * Sends one arrears digest to a guardian about a learner.
     *
     * @param  \stdClass $guardian  The guardian user record.
     * @param  int       $learnerid The learner in arrears.
     * @return bool                 True if the message was accepted for delivery.
     */
    private static function notify(\stdClass $guardian, int $learnerid): bool {
        $learner = \core_user::get_user($learnerid);
        $wardname = $learner
            ? fullname($learner)
            : get_string('guardian_user_deleted', 'local_educheckout_core');

        $subject = get_string('guardian_arrears_subject', 'local_educheckout_core', $wardname);
        $body = get_string('guardian_arrears_body', 'local_educheckout_core', (object) [
            'ward'    => $wardname,
            'balance' => format_float(charge_manager::balance($learnerid), 2),
            'url'     => (new \moodle_url(
                '/local/educheckout_core/guardian.php',
                ['learnerid' => $learnerid]
            ))->out(false),
        ]);

        return messenger::notify_user($guardian, 'guardian_alert', $subject, $body);
    }

    /**
     * Records that a guardian has been alerted about a charge.
     *
     * The unique (guardianid, chargeid) index guards against a concurrent
     * duplicate, so a pre-check keeps the common path free of exceptions.
     *
     * @param  int  $guardianid The guardian user id.
     * @param  int  $learnerid  The learner user id.
     * @param  int  $chargeid   The charge the alert covered.
     * @return void
     */
    private static function record(int $guardianid, int $learnerid, int $chargeid): void {
        global $DB;

        if ($DB->record_exists(self::TABLE, ['guardianid' => $guardianid, 'chargeid' => $chargeid])) {
            return;
        }

        $DB->insert_record(self::TABLE, (object) [
            'guardianid'  => $guardianid,
            'learnerid'   => $learnerid,
            'chargeid'    => $chargeid,
            'timecreated' => time(),
        ]);
    }
}
