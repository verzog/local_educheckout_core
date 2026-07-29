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
 * Licence and tier management for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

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
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class licence_manager {
    /** The plugin these config values belong to. */
    const COMPONENT = 'local_educheckoutsms_core';

    /** Days before expiry to warn, and within which a term may be renewed. */
    const DEFAULT_EXPIRY_WARN_DAYS = 14;

    /**
     * Returns the configured expiry warning window, in whole days.
     *
     * This single window governs both the pre-expiry warning (see the
     * expire_licences task) and the period in which a still-active term licence
     * may be renewed early (see purchase::start), so the two never diverge.
     *
     * @return int The number of days before expiry (at least 1).
     */
    public static function expiry_warn_days(): int {
        $days = (int) get_config(self::COMPONENT, 'licence_expiry_warn_days');

        return $days > 0 ? $days : self::DEFAULT_EXPIRY_WARN_DAYS;
    }

    /**
     * Sets the site's licensed billing tier.
     *
     * When the new tier covers the last counted usage — i.e. no overage
     * remains — any active grace period and the overage flag are cleared so
     * the change takes effect immediately rather than waiting for the nightly
     * task. A partial upgrade that still leaves the site above its paid tier
     * keeps the running grace window intact, so it cannot be reset (and a fresh
     * 30 days granted) by nudging the tier up one step at a time.
     *
     * @param  string $tier One of the base_provider::TIER_* constants.
     * @return void
     * @throws \invalid_parameter_exception If the tier is not a known tier.
     */
    public static function set_tier(string $tier): void {
        if (!self::is_valid_tier($tier)) {
            throw new \invalid_parameter_exception('Unknown licence tier: ' . $tier);
        }

        set_config('licensed_tier', $tier, self::COMPONENT);

        if (base_provider::get_tier_rank($tier) >= self::current_usage_rank()) {
            set_config('grace_period_start', 0, self::COMPONENT);
            set_config('grace_period_expired', 0, self::COMPONENT);
            set_config('tier_overage', 0, self::COMPONENT);
        }
    }

    /**
     * Returns the rank of the last counted usage tier, or 0 if never counted.
     *
     * The nightly task writes current_tier from the actual enrolment count.
     * Comparing a newly licensed tier against it tells us whether the site is
     * still in overage after the change, and so whether the grace period may be
     * cleared.
     *
     * @return int The current_tier rank, 0–3.
     */
    private static function current_usage_rank(): int {
        $currenttier = get_config(self::COMPONENT, 'current_tier');

        return (is_string($currenttier) && $currenttier !== '')
            ? base_provider::get_tier_rank($currenttier)
            : 0;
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
     * An optional expiry timestamp records when a term licence lapses; the
     * nightly expire_licences task revokes the pathway once it passes. An
     * expiry of zero (the default) is a perpetual licence — the manual grant
     * path uses this — and clears any expiry a previous term had left behind.
     *
     * @param  string      $pathway The pathway machine name (e.g. 'vet').
     * @param  string|null $token   The token to store; a UUID is generated if null.
     * @param  int         $expires Unix time the licence lapses, or 0 for perpetual.
     * @return string               The token that was stored.
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function license_pathway(string $pathway, ?string $token = null, int $expires = 0): string {
        $pathway = self::normalise_pathway($pathway);
        $token = ($token !== null && $token !== '') ? $token : \core\uuid::generate();

        set_config('licence_' . $pathway, $token, self::COMPONENT);
        if ($expires > 0) {
            set_config('licence_' . $pathway . '_expires', $expires, self::COMPONENT);
        } else {
            unset_config('licence_' . $pathway . '_expires', self::COMPONENT);
        }
        // A fresh grant or renewal re-arms the expiry warning: clear the flag so
        // the new term warns again when it nears its own expiry.
        unset_config('licence_' . $pathway . '_expiry_warned', self::COMPONENT);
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
        unset_config('licence_' . $pathway . '_expires', self::COMPONENT);
        unset_config('licence_' . $pathway . '_expiry_warned', self::COMPONENT);
        pathway_registry::reset_cache();
    }

    /**
     * Returns the opaque token currently stored for a pathway, or ''.
     *
     * The purchase fulfilment uses this to stay idempotent: a redelivered
     * settlement webhook whose token already matches grants nothing new.
     *
     * @param  string $pathway The pathway machine name.
     * @return string          The stored token, or '' if none.
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function get_pathway_token(string $pathway): string {
        $pathway = self::normalise_pathway($pathway);
        $token = get_config(self::COMPONENT, 'licence_' . $pathway);

        return is_string($token) ? $token : '';
    }

    /**
     * Returns the Unix time a pathway's term licence lapses, or 0 if perpetual.
     *
     * @param  string $pathway The pathway machine name.
     * @return int             The expiry timestamp, or 0 when there is none.
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function get_pathway_expiry(string $pathway): int {
        $pathway = self::normalise_pathway($pathway);
        $expires = get_config(self::COMPONENT, 'licence_' . $pathway . '_expires');

        return $expires !== false ? (int) $expires : 0;
    }

    /**
     * Records that a pre-expiry warning has been sent for a term.
     *
     * The value stored is the expiry the warning covered, so the nightly sweep
     * warns once per term rather than every night, and a renewal (a new expiry)
     * arms a fresh warning.
     *
     * @param  string $pathway The pathway machine name.
     * @param  int    $expiry  The expiry timestamp the warning was sent for.
     * @return void
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function mark_expiry_warned(string $pathway, int $expiry): void {
        $pathway = self::normalise_pathway($pathway);
        set_config('licence_' . $pathway . '_expiry_warned', $expiry, self::COMPONENT);
    }

    /**
     * Returns the expiry a pre-expiry warning was last sent for, or 0.
     *
     * @param  string $pathway The pathway machine name.
     * @return int             The warned-about expiry timestamp, or 0 if none.
     * @throws \invalid_parameter_exception If the pathway name is malformed.
     */
    public static function get_expiry_warned(string $pathway): int {
        $pathway = self::normalise_pathway($pathway);
        $warned = get_config(self::COMPONENT, 'licence_' . $pathway . '_expiry_warned');

        return $warned !== false ? (int) $warned : 0;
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
