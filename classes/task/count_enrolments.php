<?php
// This file is part of EduCheckout Platform — https://educheckout.com
//
// EduCheckout Platform is proprietary software. Unauthorised copying,
// modification, distribution, or use of this software, via any medium,
// is strictly prohibited unless explicitly authorised in writing by
// Vernon Spain.
//
// @package    local_educheckout_core
// @copyright  2025 Vernon Spain (https://educheckout.com)
// @author     Vernon Spain <hello@educheckout.com>
// @license    Proprietary — see LICENSE.txt in the plugin root for full terms

namespace local_educheckout_core\task;

defined('MOODLE_INTERNAL') || die();

use local_educheckout_core\pathway_registry;
use local_educheckout_core\base_provider;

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
 * config_plugins keys written by this task (plugin = 'local_educheckout_core'):
 *   active_enrolment_count  — int, total across all active pathways
 *   current_tier            — string, one of base_provider::TIER_* constants
 *   licensed_tier           — string, tier the site has paid for (set at purchase)
 *   tier_overage            — int 0|1, 1 if current tier exceeds licensed tier
 *   grace_period_start      — int unix timestamp, when grace period began (0 = not active)
 *   grace_period_expired    — int 0|1, 1 if grace > 30 days (warning only, never blocks)
 *   last_count_time         — int unix timestamp of last successful task run
 *   last_count_by_pathway   — JSON string, per-pathway breakdown for dashboard
 *
 * @package    local_educheckout_core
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
    public function get_name() : string
    {
        return get_string('task_count_enrolments', 'local_educheckout_core');
    }

    /**
     * Executes the nightly enrolment count and tier enforcement logic.
     *
     * @return void
     * @throws \moodle_exception On unrecoverable errors (task will be retried).
     */
    public function execute() : void
    {
        $now = time();

        mtrace('EduCheckout Platform: starting nightly enrolment count.');

        // -----------------------------------------------------------------------
        // Step 1 — Count active enrolments per pathway.
        // -----------------------------------------------------------------------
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
            }
            catch (\Throwable $e) {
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

        // -----------------------------------------------------------------------
        // Step 2 — Determine current tier.
        // -----------------------------------------------------------------------
        $currenttier  = base_provider::get_tier_for_count($total);
        $licensedtier = get_config('local_educheckout_core', 'licensed_tier');

        // Default to community if never set (fresh install, no pathway purchased yet).
        if (empty($licensedtier)) {
            $licensedtier = base_provider::TIER_COMMUNITY;
        }

        mtrace(sprintf(
            '  Current tier: %s | Licensed tier: %s',
            $currenttier,
            $licensedtier
        ));

        // -----------------------------------------------------------------------
        // Step 3 — Tier overage and grace period logic.
        // -----------------------------------------------------------------------
        $tiernumeric = $this->tier_to_numeric($currenttier);
        $licensednumeric = $this->tier_to_numeric($licensedtier);
        $overage = ($tiernumeric > $licensednumeric);

        $gracestart   = (int) get_config('local_educheckout_core', 'grace_period_start');
        $graceexpired = 0;

        if ($overage) {
            if ($gracestart === 0) {
                // Grace period begins now.
                $gracestart = $now;
                set_config('grace_period_start', $gracestart, 'local_educheckout_core');
                mtrace(sprintf(
                    '  NOTICE: tier overage detected. Grace period started. ' .
                    'Upgrade required within 30 days. (Reporting will never be blocked.)'
                ));
                $this->send_overage_notification($currenttier, $licensedtier, $total, false);
            }
            else {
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
                }
                else {
                    $remaining = (int) ceil((self::GRACE_SECONDS - $elapsed) / DAYSECS);
                    mtrace(sprintf(
                        '  NOTICE: grace period active — %d day(s) remaining.',
                        $remaining
                    ));
                }
            }
        }
        else {
            // Within tier — clear any existing grace period.
            if ($gracestart !== 0) {
                mtrace('  Tier overage resolved. Clearing grace period.');
                set_config('grace_period_start', 0, 'local_educheckout_core');
                set_config('grace_period_expired', 0, 'local_educheckout_core');
            }
            $gracestart   = 0;
            $graceexpired = 0;
        }

        // -----------------------------------------------------------------------
        // Step 4 — Write results to config_plugins.
        // -----------------------------------------------------------------------
        set_config('active_enrolment_count', $total,                          'local_educheckout_core');
        set_config('current_tier',           $currenttier,                    'local_educheckout_core');
        set_config('tier_overage',           (int) $overage,                  'local_educheckout_core');
        set_config('grace_period_expired',   $graceexpired,                   'local_educheckout_core');
        set_config('last_count_time',        $now,                            'local_educheckout_core');
        set_config('last_count_by_pathway',  json_encode($breakdown),         'local_educheckout_core');

        mtrace('EduCheckout Platform: enrolment count complete.');
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Converts a tier constant to a numeric rank for comparison.
     *
     * Community = 0, Starter = 1, Professional = 2, Enterprise = 3.
     * A higher number means a higher (more expensive) tier.
     *
     * @param  string $tier One of the base_provider::TIER_* constants.
     * @return int           Numeric rank.
     */
    private function tier_to_numeric(string $tier) : int
    {
        $map = [
            base_provider::TIER_COMMUNITY    => 0,
            base_provider::TIER_STARTER      => 1,
            base_provider::TIER_PROFESSIONAL => 2,
            base_provider::TIER_ENTERPRISE   => 3,
        ];

        return $map[$tier] ?? 0;
    }

    /**
     * Sends a tier overage notification to site administrators.
     *
     * Uses Moodle's messaging API so admins receive it via their
     * configured notification channel (email, web, etc.).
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
    ) : void {
        $admins = get_admins();

        if (empty($admins)) {
            return;
        }

        $subject = $expired
            ? get_string('notification_overage_expired_subject', 'local_educheckout_core')
            : get_string('notification_overage_subject', 'local_educheckout_core');

        $messagekey = $expired
            ? 'notification_overage_expired_body'
            : 'notification_overage_body';

        $body = get_string($messagekey, 'local_educheckout_core', [
            'count'        => $count,
            'currenttier'  => base_provider::get_tier_label($currenttier),
            'licensedtier' => base_provider::get_tier_label($licensedtier),
            'upgradeurl'   => 'https://educheckout.com/upgrade',
        ]);

        $noreplyuser = \core_user::get_noreply_user();

        foreach ($admins as $admin) {
            $message                     = new \core\message\message();
            $message->component          = 'local_educheckout_core';
            $message->name               = 'tier_overage';
            $message->userfrom           = $noreplyuser;
            $message->userto             = $admin;
            $message->subject            = $subject;
            $message->fullmessage        = $body;
            $message->fullmessageformat  = FORMAT_PLAIN;
            $message->fullmessagehtml    = text_to_html($body);
            $message->smallmessage       = $subject;
            $message->notification       = 1;

            message_send($message);
        }
    }
}
