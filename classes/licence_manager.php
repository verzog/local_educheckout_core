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
 * Licence and tier management for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core;

/**
 * Grants and revokes the licences the rest of the platform reads.
 *
 * This is the write side of licensing. Two independent things are licensed:
 *
 *  - The site's billing tier (`licensed_tier` config): how many enrolments the
 *    site has paid to support. The nightly count task compares it against the
 *    actual count and runs the grace period on overage.
 *  - Each pathway (`licence_{name}` config): an opaque token whose presence
 *    activates the pathway. base_provider::is_licensed() checks it, and the
 *    registry only counts licensed pathways.
 *
 * Tokens are opaque: any non-empty value licenses a pathway, because only an
 * administrator (or, later, a verified Stripe purchase webhook) can write one.
 * This class is the single writer of those config values so the grace-period
 * side effect of a tier change lives in exactly one place; a manual admin page
 * and the future purchase flow both go through here.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class licence_manager {
    /** The plugin these config values belong to. */
    const COMPONENT = 'local_educheckout_core';

    /**
     * Sets the site's licensed billing tier.
     *
     * Raising the tier clears any active grace period: the overage the grace
     * covered is now paid for, so the nightly task should resume from a clean
     * state rather than counting down against an obsolete limit.
     *
     * @param  string $tier One of the base_provider::TIER_* constants.
     * @return void
     * @throws \invalid_parameter_exception If the tier is not a known tier.
     */
    public static function set_tier(string $tier): void {
        if (!self::is_valid_tier($tier)) {
            throw new \invalid_parameter_exception('Unknown licence tier: ' . $tier);
        }

        $previous = self::get_tier();
        set_config('licensed_tier', $tier, self::COMPONENT);

        if (base_provider::get_tier_rank($tier) > base_provider::get_tier_rank($previous)) {
            set_config('grace_period_start', 0, self::COMPONENT);
            set_config('grace_period_expired', 0, self::COMPONENT);
            set_config('tier_overage', 0, self::COMPONENT);
        }
    }

    /**
     * Returns the site's currently licensed tier, defaulting to community.
     *
     * @return string One of the base_provider::TIER_* constants.
     */
    public static function get_tier(): string {
        $tier = get_config(self::COMPONENT, 'licensed_tier');

        return (is_string($tier) && self::is_valid_tier($tier)) ? $tier : base_provider::TIER_COMMUNITY;
    }

    /**
     * Whether a string is one of the known billing tiers.
     *
     * @param  string $tier The tier to check.
     * @return bool          True if it is a known tier.
     */
    public static function is_valid_tier(string $tier): bool {
        return in_array($tier, base_provider::get_tiers(), true);
    }

    /**
     * Licenses a pathway by storing an opaque activation token.
     *
     * @param  string      $pathway The pathway machine name (e.g. 'vet').
     * @param  string|null $token   The token to store; a UUID is generated if null.
     * @return string               The token that was stored.
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function license_pathway(string $pathway, ?string $token = null): string {
        $pathway = self::normalise_pathway($pathway);
        $token = ($token !== null && $token !== '') ? $token : \core\uuid::generate();

        set_config('licence_' . $pathway, $token, self::COMPONENT);
        pathway_registry::reset_cache();

        return $token;
    }

    /**
     * Revokes a pathway licence, deactivating the pathway.
     *
     * @param  string $pathway The pathway machine name.
     * @return void
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function revoke_pathway(string $pathway): void {
        $pathway = self::normalise_pathway($pathway);

        unset_config('licence_' . $pathway, self::COMPONENT);
        pathway_registry::reset_cache();
    }

    /**
     * Whether a pathway currently holds a licence token.
     *
     * @param  string $pathway The pathway machine name.
     * @return bool             True if a non-empty token is stored.
     */
    public static function is_pathway_licensed(string $pathway): bool {
        $pathway = self::normalise_pathway($pathway);

        return !empty(get_config(self::COMPONENT, 'licence_' . $pathway));
    }

    /**
     * Normalises and validates a pathway machine name.
     *
     * Pathway names are lowercase alphanumeric (matching the DB 'pathway'
     * column and the config key they compose), so anything else is rejected
     * before it can build a config key.
     *
     * @param  string $pathway The raw pathway name.
     * @return string          The normalised name.
     * @throws \invalid_parameter_exception If the name is empty or malformed.
     */
    private static function normalise_pathway(string $pathway): string {
        $clean = \core_text::strtolower(trim($pathway));

        if ($clean === '' || !preg_match('/^[a-z0-9]+$/', $clean)) {
            throw new \invalid_parameter_exception('Invalid pathway name: ' . $pathway);
        }

        return $clean;
    }
}
