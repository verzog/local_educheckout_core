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
 * Nightly enrolment-count and tier task for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\pathway_registry;
use local_educheckoutsms_core\base_provider;
use local_educheckoutsms_core\messenger;

/**
 * Nightly active enrolment count and tier enforcement task.
 *
 * Runs at 02:00 Australia/Sydney time (configured in db/tasks.php).
 *
 * What this task does:
 *   1. Asks the pathway registry for all active (installed + licensed) pathways.
 *   2. Calls count_active_enrolments() on each and sums the total.
 *   3. Determines the current billing tier from the total.
 *   4. Compares against the tier the site has paid for (stored in config_plugins).
 *   5. If over the paid tier, starts or continues the 30-day grace period.
 *   6. Writes results to config_plugins for the dashboard and reporting plugins.
 *
 * IMPORTANT — this task NEVER hard-blocks or disables any plugin.
 * Grace period expiry produces an escalating notification only.
 * Reporting plugins read the grace period flag and display a warning,
 * but they continue to function throughout.
 *
 * Kill-switch: the 'enable_enrolment_count' config flag (General settings)
 * disables this task entirely without a code change — see CLAUDE.md §8.
 *
 * config_plugins keys written by this task (plugin = 'local_educheckoutsms_core'):
 *   active_enrolment_count  — int, total across all active pathways
 *   current_tier            — string, one of base_provider::TIER_* constants
 *   licensed_tier           — string, tier the site has paid for (set at purchase)
 *   tier_overage            — int 0|1, 1 if current tier exceeds licensed tier
 *   grace_period_start      — int unix timestamp, when grace period began (0 = not active)
 *   grace_period_expired    — int 0|1, 1 if grace > 30 days (warning only, never blocks)
 *   last_count_time         — int unix timestamp of last successful task run
 *   last_count_by_pathway   — JSON string, per-pathway breakdown for dashboard
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class count_enrolments extends \core\task\scheduled_task
{
    /** Grace period duration in seconds: 30 days. */
    const GRACE_SECONDS = 30 * DAYSECS;

    /**
     * Returns the human-readable name for this task shown in Site Admin → Tasks.
     *
     * @return string Task name from lang string.
     */
    public function get_name(): string {
        return get_string('task_count_enrolments', 'local_educheckoutsms_core');
    }

    /**
     * Executes the nightly enrolment count and tier enforcement logic.
     *
     * @return void
     * @throws \moodle_exception On unrecoverable errors (task will be retried).
     */
    public function execute(): void {
        $now = time();

        // Kill-switch (CLAUDE.md §8): an admin can halt this task from the
        // General settings page without a code change, for when counts or
        // overage notices misfire in production. An unset value means enabled;
        // only an explicitly unticked checkbox disables the run.
        if ((string) get_config('local_educheckoutsms_core', 'enable_enrolment_count') === '0') {
            mtrace('EducheckoutSMS Platform: nightly enrolment count is disabled (kill-switch). Skipping.');
            return;
        }

        mtrace('EducheckoutSMS Platform: starting nightly enrolment count.');

        // Step 1 — Count active enrolments per pathway.
        $pathways       = pathway_registry::get_active_pathways();
        $total          = 0;
        $breakdown      = [];

        if (empty($pathways)) {
            mtrace('  No active pathways found. Writing zero count.');
        }

        foreach ($pathways as $name => $providerclass) {
            try {
                $count = $providerclass::count_active_enrolments();
                $breakdown[$name] = $count;
                $total += $count;
                mtrace(sprintf('  Pathway %-20s %d active enrolments.', $name, $count));
            } catch (\Throwable $e) {
                // Log and continue — one pathway failure must not abort the whole task.
                mtrace(sprintf(
                    '  WARNING: could not count enrolments for pathway "%s": %s',
                    $name,
                    $e->getMessage()
                ));
                $breakdown[$name] = -1; // Sentinel: count unavailable.
            }
        }

        mtrace(sprintf('  Total active enrolments: %d', $total));

        // Step 2 — Determine current tier.
        $currenttier  = base_provider::get_tier_for_count($total);
        $licensedtier = get_config('local_educheckoutsms_core', 'licensed_tier');

        // Default to community if never set (fresh install, no pathway purchased yet).
        if (empty($licensedtier)) {
            $licensedtier = base_provider::TIER_COMMUNITY;
        }

        mtrace(sprintf(
            '  Current tier: %s | Licensed tier: %s',
            $currenttier,
            $licensedtier
        ));

        // Step 3 — Tier overage and grace period logic.
        $tiernumeric = base_provider::get_tier_rank($currenttier);
        $licensednumeric = base_provider::get_tier_rank($licensedtier);
        $overage = ($tiernumeric > $licensednumeric);

        $gracestart   = (int) get_config('local_educheckoutsms_core', 'grace_period_start');
        $graceexpired = 0;

        if ($overage) {
            if ($gracestart === 0) {
                // Grace period begins now.
                $gracestart = $now;
                set_config('grace_period_start', $gracestart, 'local_educheckoutsms_core');
                mtrace(sprintf(
                    '  NOTICE: tier overage detected. Grace period started. ' .
                    'Upgrade required within 30 days. (Reporting will never be blocked.)'
                ));
                $this->send_overage_notification($currenttier, $licensedtier, $total, false);
            } else {
                $elapsed = $now - $gracestart;

                if ($elapsed > self::GRACE_SECONDS) {
                    $graceexpired = 1;
                    mtrace(sprintf(
                        '  WARNING: grace period has expired (%d days since %s). ' .
                        'Please upgrade your tier. Reporting continues unblocked.',
                        (int) ($elapsed / DAYSECS),
                        userdate($gracestart, get_string('strftimedatetimeshort', 'langconfig'))
                    ));
                    $this->send_overage_notification($currenttier, $licensedtier, $total, true);
                } else {
                    $remaining = (int) ceil((self::GRACE_SECONDS - $elapsed) / DAYSECS);
                    mtrace(sprintf(
                        '  NOTICE: grace period active — %d day(s) remaining.',
                        $remaining
                    ));
                }
            }
        } else {
            // Within tier — clear any existing grace period.
            if ($gracestart !== 0) {
                mtrace('  Tier overage resolved. Clearing grace period.');
                set_config('grace_period_start', 0, 'local_educheckoutsms_core');
                set_config('grace_period_expired', 0, 'local_educheckoutsms_core');
            }
            $gracestart   = 0;
            $graceexpired = 0;
        }

        // Step 4 — Write results to config_plugins.
        set_config('active_enrolment_count', $total, 'local_educheckoutsms_core');
        set_config('current_tier', $currenttier, 'local_educheckoutsms_core');
        set_config('tier_overage', (int) $overage, 'local_educheckoutsms_core');
        set_config('grace_period_expired', $graceexpired, 'local_educheckoutsms_core');
        set_config('last_count_time', $now, 'local_educheckoutsms_core');
        set_config('last_count_by_pathway', json_encode($breakdown), 'local_educheckoutsms_core');

        mtrace('EducheckoutSMS Platform: enrolment count complete.');
    }

    // Private helpers.

    /**
     * Sends a tier overage notification to site administrators.
     *
     * Delivery goes through the platform messenger, so the email_enabled
     * kill-switch and the configured sender name apply; admins receive it via
     * their own notification channel (email, web, etc.).
     *
     * @param  string $currenttier  The tier the site is now on.
     * @param  string $licensedtier The tier the site has paid for.
     * @param  int    $count        Current active enrolment count.
     * @param  bool   $expired      True if the 30-day grace period has expired.
     * @return void
     */
    private function send_overage_notification(
        string $currenttier,
        string $licensedtier,
        int $count,
        bool $expired
    ): void {
        $subject = $expired
            ? get_string('notification_overage_expired_subject', 'local_educheckoutsms_core')
            : get_string('notification_overage_subject', 'local_educheckoutsms_core');

        $messagekey = $expired
            ? 'notification_overage_expired_body'
            : 'notification_overage_body';

        $body = get_string($messagekey, 'local_educheckoutsms_core', [
            'count'        => $count,
            'currenttier'  => base_provider::get_tier_label($currenttier),
            'licensedtier' => base_provider::get_tier_label($licensedtier),
            'upgradeurl'   => 'https://educheckout.com/upgrade',
        ]);

        messenger::notify_admins('tier_overage', $subject, $body);
    }
}
