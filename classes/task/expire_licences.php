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
 * Expiry sweep for purchased term pathway licences.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\task;

use local_educheckout_core\licence_manager;
use local_educheckout_core\messenger;
use local_educheckout_core\pathway_registry;

/**
 * Warns about, then revokes, purchased term pathway licences.
 *
 * A term licence stores the Unix time it expires (see licence_manager); this
 * network-free nightly sweep does two things per pathway. It warns
 * administrators once when a licence enters its warning window (the configured
 * licence_expiry_warn_days), so a renewal can happen before service lapses; and
 * it revokes any licence whose expiry has passed, so a lapsed term stops
 * activating the pathway. Perpetual licences (expiry 0, the manual-grant path)
 * are left untouched. Because enforcement is a revoke rather than a read-path
 * check, the licensed state stays consistent for every reader until the sweep
 * runs; a lapsed licence keeps working for at most a day.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class expire_licences extends \core\task\scheduled_task {
    /** Warning window (days before expiry) used when the setting is unset. */
    const DEFAULT_WARN_DAYS = 14;

    /**
     * Returns the task name shown in the admin task list.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_expire_licences', 'local_educheckout_core');
    }

    /**
     * Warns about soon-to-lapse licences and revokes expired ones.
     *
     * @return void
     */
    public function execute(): void {
        // Kill-switch (CLAUDE.md §8): unticking pauses both the warning and the
        // revocation, for example during a billing dispute, without a code change.
        if ((string) get_config('local_educheckout_core', 'enable_licence_expiry') === '0') {
            mtrace('local_educheckout_core: licence expiry sweep is disabled; skipping.');
            return;
        }

        $now = time();
        // A duration window, not a calendar boundary, so plain seconds maths is
        // safe here (CLAUDE.md §5.6 concerns day-boundary arithmetic).
        $warnwindow = self::warn_window_days() * DAYSECS;
        $warned = 0;
        $expired = 0;

        foreach (array_keys(pathway_registry::get_all_known_pathways()) as $pathway) {
            if (!licence_manager::is_pathway_licensed($pathway)) {
                continue;
            }

            $expiry = licence_manager::get_pathway_expiry($pathway);
            if ($expiry <= 0) {
                // Perpetual licence: nothing to warn about or revoke.
                continue;
            }

            if ($expiry <= $now) {
                licence_manager::revoke_pathway($pathway);
                $expired++;
                mtrace('local_educheckout_core: revoked expired licence for pathway "' . $pathway . '".');
            } else if ($expiry <= $now + $warnwindow) {
                // Within the warning window. Warn once per term, and only while
                // notifications are enabled: gating the warned flag on the
                // messenger kill-switch (rather than message_send()'s return
                // value) means a night with email off defers the single reminder
                // instead of silently spending it.
                $unwarned = licence_manager::get_expiry_warned($pathway) !== $expiry;
                if ($unwarned && messenger::is_enabled()) {
                    $this->warn_admins($pathway, $expiry);
                    licence_manager::mark_expiry_warned($pathway, $expiry);
                    $warned++;
                    mtrace('local_educheckout_core: warned about the soon-to-lapse licence for pathway "' . $pathway . '".');
                }
            }
        }

        mtrace('local_educheckout_core: warned ' . $warned . ' and expired ' . $expired . ' term licence(s).');
    }

    /**
     * Returns the configured warning window in whole days.
     *
     * @return int The number of days before expiry to warn (at least 1).
     */
    private static function warn_window_days(): int {
        $days = (int) get_config('local_educheckout_core', 'licence_expiry_warn_days');

        return $days > 0 ? $days : self::DEFAULT_WARN_DAYS;
    }

    /**
     * Sends the pre-expiry warning to site administrators via the messenger.
     *
     * The messenger kill-switch is checked by the caller before this runs, so
     * the notification is only built when it will actually be dispatched.
     *
     * @param  string $pathway The pathway machine name whose licence lapses soon.
     * @param  int    $expiry  The expiry timestamp.
     * @return void
     */
    private function warn_admins(string $pathway, int $expiry): void {
        $data = (object) [
            'pathway' => $this->pathway_label($pathway),
            'date'    => userdate($expiry),
            'days'    => max(0, (int) ceil(($expiry - time()) / DAYSECS)),
        ];

        $subject = get_string('notification_licence_expiry_subject', 'local_educheckout_core', $data);
        $body = get_string('notification_licence_expiry_body', 'local_educheckout_core', $data);

        messenger::notify_admins('licence_expiry', $subject, $body);
    }

    /**
     * Returns a human-readable label for a pathway.
     *
     * Prefers the localised pathway_{name} string, dropping back to the machine
     * name only when it is missing.
     *
     * @param  string $pathway The pathway machine name.
     * @return string          A display label.
     */
    private function pathway_label(string $pathway): string {
        $key = 'pathway_' . $pathway;

        if (get_string_manager()->string_exists($key, 'local_educheckout_core')) {
            return get_string($key, 'local_educheckout_core');
        }

        return $pathway;
    }
}
