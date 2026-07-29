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
 * Unit tests for the EducheckoutSMS Platform licence manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for licence and tier writes.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\licence_manager
 */
final class licence_manager_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Setting a valid tier stores it and reads back.
     *
     * @return void
     */
    public function test_set_and_get_tier(): void {
        licence_manager::set_tier(base_provider::TIER_PROFESSIONAL);

        $this->assertSame(base_provider::TIER_PROFESSIONAL, licence_manager::get_tier());
        $this->assertSame(
            base_provider::TIER_PROFESSIONAL,
            get_config('local_educheckoutsms_core', 'licensed_tier')
        );
    }

    /**
     * An unknown tier is rejected before anything is written.
     *
     * @return void
     */
    public function test_set_tier_rejects_unknown_tier(): void {
        $this->expectException(\invalid_parameter_exception::class);
        licence_manager::set_tier('platinum');
    }

    /**
     * The tier defaults to community when unset or invalid.
     *
     * @return void
     */
    public function test_get_tier_defaults_to_community(): void {
        $this->assertSame(base_provider::TIER_COMMUNITY, licence_manager::get_tier());

        // A stray invalid stored value still resolves to community.
        set_config('licensed_tier', 'bogus', 'local_educheckoutsms_core');
        $this->assertSame(base_provider::TIER_COMMUNITY, licence_manager::get_tier());
    }

    /**
     * Licensing a tier that covers the counted usage clears the grace period.
     *
     * @return void
     */
    public function test_licensing_to_cover_usage_clears_grace_period(): void {
        // The site is counted at professional usage but only licensed for community.
        set_config('current_tier', base_provider::TIER_PROFESSIONAL, 'local_educheckoutsms_core');
        set_config('licensed_tier', base_provider::TIER_COMMUNITY, 'local_educheckoutsms_core');
        set_config('grace_period_start', 1000, 'local_educheckoutsms_core');
        set_config('grace_period_expired', 1, 'local_educheckoutsms_core');
        set_config('tier_overage', 1, 'local_educheckoutsms_core');

        // Licensing exactly to the usage tier removes the overage, so grace clears.
        licence_manager::set_tier(base_provider::TIER_PROFESSIONAL);

        $this->assertSame('0', get_config('local_educheckoutsms_core', 'grace_period_start'));
        $this->assertSame('0', get_config('local_educheckoutsms_core', 'grace_period_expired'));
        $this->assertSame('0', get_config('local_educheckoutsms_core', 'tier_overage'));
    }

    /**
     * A partial upgrade that still leaves the site over its tier keeps grace.
     *
     * @return void
     */
    public function test_partial_upgrade_keeps_grace_period(): void {
        // The site is counted at professional usage but only licensed for community.
        set_config('current_tier', base_provider::TIER_PROFESSIONAL, 'local_educheckoutsms_core');
        set_config('licensed_tier', base_provider::TIER_COMMUNITY, 'local_educheckoutsms_core');
        set_config('grace_period_start', 1000, 'local_educheckoutsms_core');
        set_config('tier_overage', 1, 'local_educheckoutsms_core');

        // Nudging up to starter is still below the counted usage, so grace holds.
        licence_manager::set_tier(base_provider::TIER_STARTER);

        $this->assertSame('1000', get_config('local_educheckoutsms_core', 'grace_period_start'));
        $this->assertSame('1', get_config('local_educheckoutsms_core', 'tier_overage'));
    }

    /**
     * With no counted usage yet, licensing any tier clears a stale grace period.
     *
     * @return void
     */
    public function test_licensing_with_no_usage_clears_grace_period(): void {
        // No current_tier has been written by the nightly task, so usage ranks community.
        set_config('licensed_tier', base_provider::TIER_COMMUNITY, 'local_educheckoutsms_core');
        set_config('grace_period_start', 1000, 'local_educheckoutsms_core');
        set_config('tier_overage', 1, 'local_educheckoutsms_core');

        licence_manager::set_tier(base_provider::TIER_ENTERPRISE);

        $this->assertSame('0', get_config('local_educheckoutsms_core', 'grace_period_start'));
        $this->assertSame('0', get_config('local_educheckoutsms_core', 'tier_overage'));
    }

    /**
     * Licensing a pathway stores a token; revoking clears it.
     *
     * @return void
     */
    public function test_license_and_revoke_pathway(): void {
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));

        $token = licence_manager::license_pathway('vet');
        $this->assertNotEmpty($token);
        $this->assertTrue(licence_manager::is_pathway_licensed('vet'));
        $this->assertSame($token, get_config('local_educheckoutsms_core', 'licence_vet'));

        licence_manager::revoke_pathway('vet');
        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
        $this->assertFalse(get_config('local_educheckoutsms_core', 'licence_vet'));
    }

    /**
     * A term licence stores its expiry; a perpetual grant clears any prior one.
     *
     * @return void
     */
    public function test_license_pathway_expiry_handling(): void {
        licence_manager::license_pathway('vet', 'purchase-1', 1700000000);
        $this->assertSame(1700000000, licence_manager::get_pathway_expiry('vet'));
        $this->assertSame('purchase-1', licence_manager::get_pathway_token('vet'));

        // Re-granting perpetually (the manual path) clears the stored expiry.
        licence_manager::license_pathway('vet');
        $this->assertSame(0, licence_manager::get_pathway_expiry('vet'));

        // An unset pathway reports no expiry and no token.
        $this->assertSame(0, licence_manager::get_pathway_expiry('he'));
        $this->assertSame('', licence_manager::get_pathway_token('he'));
    }

    /**
     * The expiry-warned flag is stored, cleared on renewal, and on revoke.
     *
     * @return void
     */
    public function test_expiry_warned_flag_lifecycle(): void {
        licence_manager::license_pathway('vet', 'purchase-1', 2000000000);
        licence_manager::mark_expiry_warned('vet', 2000000000);
        $this->assertSame(2000000000, licence_manager::get_expiry_warned('vet'));

        // Re-granting (a renewal) clears the flag so the new term warns again.
        licence_manager::license_pathway('vet', 'purchase-2', 2100000000);
        $this->assertSame(0, licence_manager::get_expiry_warned('vet'));

        // Revoking clears it too.
        licence_manager::mark_expiry_warned('vet', 2100000000);
        licence_manager::revoke_pathway('vet');
        $this->assertSame(0, licence_manager::get_expiry_warned('vet'));
    }

    /**
     * The expiry warning window reads the setting and defaults to 14.
     *
     * @return void
     */
    public function test_expiry_warn_days(): void {
        $this->assertSame(14, licence_manager::expiry_warn_days());

        set_config('licence_expiry_warn_days', '7', 'local_educheckoutsms_core');
        $this->assertSame(7, licence_manager::expiry_warn_days());

        // A zero or missing value falls back to the default.
        set_config('licence_expiry_warn_days', '0', 'local_educheckoutsms_core');
        $this->assertSame(14, licence_manager::expiry_warn_days());
    }

    /**
     * Revoking a term licence clears both its token and its expiry.
     *
     * @return void
     */
    public function test_revoke_clears_expiry(): void {
        licence_manager::license_pathway('vet', 'purchase-1', 1700000000);

        licence_manager::revoke_pathway('vet');

        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
        $this->assertSame(0, licence_manager::get_pathway_expiry('vet'));
        $this->assertFalse(get_config('local_educheckoutsms_core', 'licence_vet_expires'));
    }

    /**
     * A supplied token is stored verbatim; otherwise one is generated.
     *
     * @return void
     */
    public function test_license_pathway_token_handling(): void {
        $this->assertSame('tok-abc', licence_manager::license_pathway('he', 'tok-abc'));
        $this->assertSame('tok-abc', get_config('local_educheckoutsms_core', 'licence_he'));

        // An empty token is treated as "generate one for me".
        $generated = licence_manager::license_pathway('membership', '');
        $this->assertNotEmpty($generated);
    }

    /**
     * Pathway names are normalised to lowercase before composing the key.
     *
     * @return void
     */
    public function test_pathway_name_is_normalised(): void {
        licence_manager::license_pathway('  VET  ');

        $this->assertTrue(licence_manager::is_pathway_licensed('vet'));
        $this->assertNotEmpty(get_config('local_educheckoutsms_core', 'licence_vet'));
    }

    /**
     * A malformed pathway name is rejected before it can build a config key.
     *
     * @return void
     */
    public function test_malformed_pathway_name_rejected(): void {
        $this->expectException(\invalid_parameter_exception::class);
        licence_manager::license_pathway('vet; drop');
    }

    /**
     * An empty pathway name is rejected.
     *
     * @return void
     */
    public function test_empty_pathway_name_rejected(): void {
        $this->expectException(\invalid_parameter_exception::class);
        licence_manager::revoke_pathway('   ');
    }
}
