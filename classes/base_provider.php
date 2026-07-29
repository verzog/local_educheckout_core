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
 * Abstract base provider contract for EducheckoutSMS Platform pathways.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Abstract base provider for EducheckoutSMS Platform pathways.
 *
 * Every pathway plugin (local_educheckoutsms_vet, local_educheckoutsms_he,
 * local_educheckoutsms_membership, local_educheckoutsms_shortcourses) must contain
 * a class that extends this base_provider and implements all abstract methods.
 *
 * The pathway registry (pathway_registry) discovers installed pathways by
 * scanning for subclasses of this class and calling their static methods.
 *
 * Convention: each pathway's provider class must live at:
 *   local/educheckoutsms_{name}/classes/pathway_provider.php
 *   namespace: local_educheckoutsms_{name}
 *   class:     pathway_provider extends \local_educheckoutsms_core\base_provider
 *
 * Each pathway also declares its own subplugin type and base_provider for
 * its own addons to extend — this class is only the core → pathway contract.
 *
 * Enrolment counting and tier enforcement:
 *   The nightly scheduled task calls count_active_enrolments() on each
 *   registered pathway and aggregates the results. The total is written to
 *   config_plugins and determines the billing tier. Pathways must count only
 *   enrolments they own (tagged with their pathway name) to avoid double
 *   counting.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
abstract class base_provider
{
    // Tier constants — shared across all pathways.
    // Thresholds are checked against the aggregated active enrolment count
    // stored in config_plugins by the nightly scheduled task.

    /** Community tier: 0–100 active enrolments. Core only — no pathway yet. */
    const TIER_COMMUNITY    = 'community';

    /** Starter tier: 101–500 active enrolments. */
    const TIER_STARTER      = 'starter';

    /** Professional tier: 501–2,500 active enrolments. */
    const TIER_PROFESSIONAL = 'professional';

    /** Enterprise tier: 2,500+ active enrolments. */
    const TIER_ENTERPRISE   = 'enterprise';

    /** Enrolment threshold: community → starter. */
    const THRESHOLD_STARTER      = 101;

    /** Enrolment threshold: starter → professional. */
    const THRESHOLD_PROFESSIONAL = 501;

    /** Enrolment threshold: professional → enterprise. */
    const THRESHOLD_ENTERPRISE   = 2501;

    // Identity — must be overridden by each pathway.

    /**
     * Returns the machine-readable pathway identifier.
     *
     * Used as the 'pathway' tag in mdl_educheckoutsms_core_enrolments and other
     * tables. Must be unique across all installed pathways.
     *
     * Examples: 'vet', 'he', 'membership', 'shortcourses'
     *
     * @return string Lowercase alphanumeric identifier, no spaces.
     */
    abstract public static function get_name(): string;

    /**
     * Returns the Frankenstyle component name of the pathway plugin.
     *
     * Examples: 'local_educheckoutsms_vet', 'local_educheckoutsms_membership'
     *
     * @return string Frankenstyle plugin name.
     */
    abstract public static function get_component(): string;

    /**
     * Returns the human-readable label for this pathway.
     *
     * Shown in the admin UI, dashboard, and pathway registry listing.
     * Must use AU/UK English spelling.
     *
     * @return string Human-readable label, e.g. 'VET pathway'.
     */
    abstract public static function get_label(): string;

    /**
     * Returns a short description of what this pathway provides.
     *
     * Shown in the admin pathway registry page.
     *
     * @return string One or two sentences, plain text, AU/UK English.
     */
    abstract public static function get_description(): string;

    // Installation and licensing.

    /**
     * Returns true if the pathway plugin is currently installed on this site.
     *
     * The default implementation checks Moodle's plugin manager. Pathways
     * do not need to override this unless they have unusual install states.
     *
     * @return bool True if installed and not missing.
     */
    public static function is_installed(): bool {
        $pluginmanager = \core_plugin_manager::instance();
        $info = $pluginmanager->get_plugin_info(static::get_component());
        return ($info !== null && !$info->is_missing_from_disk());
    }

    /**
     * Returns true if this pathway has a valid licence on this site.
     *
     * The default implementation checks config_plugins for a licence token
     * stored by the licensing system. Pathways should not override this —
     * licence validation is owned by local_educheckoutsms_core.
     *
     * @return bool True if licensed.
     */
    public static function is_licensed(): bool {
        // Licence token stored by the core licensing system during activation.
        // Format: local_educheckoutsms_core/licence_{pathway_name}.
        $token = get_config('local_educheckoutsms_core', 'licence_' . static::get_name());
        return !empty($token);
    }

    // Enrolment counting — used by the nightly tier task.

    /**
     * Returns the number of active enrolments owned by this pathway.
     *
     * "Active" means status = 0 in mdl_educheckoutsms_core_enrolments, filtered
     * to rows where pathway = static::get_name(). Pathways must NOT count
     * enrolments from other pathways.
     *
     * This method is called by the nightly scheduled task. It must be
     * efficient — use a direct DB query, not a recordset loop.
     *
     * @return int Count of active enrolments for this pathway.
     */
    abstract public static function count_active_enrolments(): int;

    // Enrolment ownership — called by the observer at enrolment time.

    /**
     * Returns true if this pathway considers itself the owner of a given
     * user/course enrolment.
     *
     * Called by the event observer (classes/observer.php) when a new
     * enrolment is created. The first pathway to return true is tagged
     * as the owner in mdl_educheckoutsms_core_enrolments.
     *
     * Implementation guidance per pathway:
     *   VET:          return true if the course has a UoC mapping in the VET
     *                 pathway tables, OR if the enrolment came via enrol_educheckout
     *                 and the order contains a VET product.
     *   HE:           return true if the course has a unit of study record
     *                 in the HE pathway tables.
     *   Membership:   return true if the course is flagged as member-only
     *                 in the membership pathway tables.
     *   Short Courses: return true if the course is registered in the short
     *                 courses catalogue.
     *
     * Performance note: this method is called once per new enrolment.
     * Implementations should use a single indexed DB lookup — never a
     * full table scan or an expensive join.
     *
     * @param  int  $userid   Moodle user ID being enrolled.
     * @param  int  $courseid Moodle course ID being enrolled in.
     * @return bool           True if this pathway claims ownership.
     */
    abstract public static function owns_enrolment(int $userid, int $courseid): bool;

    // Admin navigation — called by settings.php of each pathway plugin.

    /**
     * Registers this pathway's admin sub-category and pages under the
     * 'educheckoutsms_core' parent category.
     *
     * Called from the pathway plugin's own settings.php during page load.
     * The pathway is responsible for creating its own admin_category and
     * admin_settingpage/admin_externalpage entries.
     *
     * Pattern:
     *   $ADMIN->add('educheckoutsms_core', new admin_category('educheckoutsms_vet', ...));
     *   $ADMIN->add('educheckoutsms_vet', new admin_settingpage(...));
     *
     * @param \admin_root $admin The Moodle admin root object ($ADMIN).
     * @return void
     */
    abstract public static function register_admin_pages(\admin_root $admin): void;

    // Dashboard integration — called by block_educheckoutsms_dashboard.

    /**
     * Returns summary data for display on the EducheckoutSMS Platform dashboard.
     *
     * The dashboard block calls this method on each registered pathway and
     * renders the returned array. Return an empty array if the pathway has
     * nothing to show (e.g. no data yet).
     *
     * Expected array structure — all keys are optional:
     * [
     *   'enrolment_count'  => int,    // active enrolments
     *   'alerts'           => [],     // array of ['level'=>'warning|error', 'message'=>string]
     *   'metrics'          => [],     // array of ['label'=>string, 'value'=>string]
     *   'quick_links'      => [],     // array of ['label'=>string, 'url'=>moodle_url]
     * ]
     *
     * @return array Dashboard summary data for this pathway.
     */
    abstract public static function get_dashboard_summary(): array;

    // Tier helpers — concrete, shared across all pathways.

    /**
     * Returns the tier label for a given enrolment count.
     *
     * Compares against the constants defined in this class. Used by the
     * nightly task and the dashboard to display the current tier.
     *
     * @param  int    $count Active enrolment count.
     * @return string One of the TIER_* constant values.
     */
    public static function get_tier_for_count(int $count): string {
        if ($count >= self::THRESHOLD_ENTERPRISE) {
            return self::TIER_ENTERPRISE;
        }

        if ($count >= self::THRESHOLD_PROFESSIONAL) {
            return self::TIER_PROFESSIONAL;
        }

        if ($count >= self::THRESHOLD_STARTER) {
            return self::TIER_STARTER;
        }

        return self::TIER_COMMUNITY;
    }

    /**
     * Returns the numeric rank of a tier for ordering and comparison.
     *
     * Community = 0, Starter = 1, Professional = 2, Enterprise = 3 — a higher
     * number is a higher (more expensive) tier. An unknown tier ranks as
     * Community. This is the single source of truth for tier ordering, used by
     * the nightly overage check and the licensing manager.
     *
     * @param  string $tier One of the TIER_* constants.
     * @return int           Numeric rank, 0–3.
     */
    public static function get_tier_rank(string $tier): int {
        $ranks = [
            self::TIER_COMMUNITY    => 0,
            self::TIER_STARTER      => 1,
            self::TIER_PROFESSIONAL => 2,
            self::TIER_ENTERPRISE   => 3,
        ];

        return $ranks[$tier] ?? 0;
    }

    /**
     * Returns all tier constants in ascending rank order.
     *
     * @return string[] The TIER_* values, lowest tier first.
     */
    public static function get_tiers(): array {
        return [
            self::TIER_COMMUNITY,
            self::TIER_STARTER,
            self::TIER_PROFESSIONAL,
            self::TIER_ENTERPRISE,
        ];
    }

    /**
     * Returns a localised human-readable label for a tier constant.
     *
     * @param  string $tier One of the TIER_* constants.
     * @return string        Localised label from lang/en strings.
     */
    public static function get_tier_label(string $tier): string {
        $map = [
            self::TIER_COMMUNITY    => get_string('enrolment_tier_community', 'local_educheckoutsms_core'),
            self::TIER_STARTER      => get_string('enrolment_tier_starter', 'local_educheckoutsms_core'),
            self::TIER_PROFESSIONAL => get_string('enrolment_tier_professional', 'local_educheckoutsms_core'),
            self::TIER_ENTERPRISE   => get_string('enrolment_tier_enterprise', 'local_educheckoutsms_core'),
        ];

        return $map[$tier] ?? $tier;
    }
}
