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
 * Unit tests for the EducheckoutSMS Platform base provider tier helpers.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for base_provider's concrete, shared tier-helper logic.
 *
 * These cover the billing-critical mapping from an active enrolment count to a
 * tier (get_tier_for_count) and the tier-to-label lookup (get_tier_label). Both
 * are static and pure, so they need no installed pathway plugin. The boundary
 * cases pin the exact thresholds the nightly task relies on, so an off-by-one
 * edit to a THRESHOLD_* constant is caught here rather than mischarging a site.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\base_provider
 */
final class base_provider_test extends \advanced_testcase {
    /**
     * Data provider: enrolment counts mapped to their expected tier.
     *
     * Each case sits on a tier boundary (the threshold itself and the value one
     * below it) so the comparison operators are pinned exactly.
     *
     * @return array List of [count, expected tier] cases keyed by description.
     */
    public static function tier_for_count_provider(): array {
        return [
            'negative is treated as community' => [-5, base_provider::TIER_COMMUNITY],
            'zero is community'                => [0, base_provider::TIER_COMMUNITY],
            'one is community'                 => [1, base_provider::TIER_COMMUNITY],
            'top of community band'            => [100, base_provider::TIER_COMMUNITY],
            'starter lower bound'              => [101, base_provider::TIER_STARTER],
            'top of starter band'              => [500, base_provider::TIER_STARTER],
            'professional lower bound'         => [501, base_provider::TIER_PROFESSIONAL],
            'top of professional band'         => [2500, base_provider::TIER_PROFESSIONAL],
            'enterprise lower bound'           => [2501, base_provider::TIER_ENTERPRISE],
            'well into enterprise'             => [100000, base_provider::TIER_ENTERPRISE],
        ];
    }

    /**
     * get_tier_for_count() returns the correct tier across every band boundary.
     *
     * @dataProvider tier_for_count_provider
     * @param int    $count    Active enrolment count.
     * @param string $expected Expected tier constant.
     * @return void
     */
    public function test_get_tier_for_count(int $count, string $expected): void {
        $this->assertSame($expected, base_provider::get_tier_for_count($count));
    }

    /**
     * Each tier constant resolves to its own distinct, localised label.
     *
     * Asserting against the language strings directly catches a mis-wired key
     * (for example community accidentally mapped to the starter string).
     *
     * @return void
     */
    public function test_get_tier_label_known_tiers(): void {
        $labels = [
            base_provider::TIER_COMMUNITY    => get_string('enrolment_tier_community', 'local_educheckoutsms_core'),
            base_provider::TIER_STARTER      => get_string('enrolment_tier_starter', 'local_educheckoutsms_core'),
            base_provider::TIER_PROFESSIONAL => get_string('enrolment_tier_professional', 'local_educheckoutsms_core'),
            base_provider::TIER_ENTERPRISE   => get_string('enrolment_tier_enterprise', 'local_educheckoutsms_core'),
        ];

        foreach ($labels as $tier => $expectedlabel) {
            $this->assertSame($expectedlabel, base_provider::get_tier_label($tier));
        }

        // Every tier must produce a different label, so none collide on screen.
        $this->assertSame(count($labels), count(array_unique($labels)));
    }

    /**
     * An unrecognised tier falls back to the raw value rather than erroring.
     *
     * @return void
     */
    public function test_get_tier_label_unknown_falls_back_to_input(): void {
        $this->assertSame('not_a_tier', base_provider::get_tier_label('not_a_tier'));
    }

    /**
     * The tier thresholds ascend, and each boundary flips the tier exactly once.
     *
     * This guards the invariant the bands depend on: crossing a threshold moves
     * up exactly one tier, and the value immediately below it stays on the lower
     * tier.
     *
     * @return void
     */
    public function test_tier_thresholds_are_consistent(): void {
        $this->assertLessThan(base_provider::THRESHOLD_PROFESSIONAL, base_provider::THRESHOLD_STARTER);
        $this->assertLessThan(base_provider::THRESHOLD_ENTERPRISE, base_provider::THRESHOLD_PROFESSIONAL);

        $this->assertSame(
            base_provider::TIER_COMMUNITY,
            base_provider::get_tier_for_count(base_provider::THRESHOLD_STARTER - 1)
        );
        $this->assertSame(
            base_provider::TIER_STARTER,
            base_provider::get_tier_for_count(base_provider::THRESHOLD_STARTER)
        );
        $this->assertSame(
            base_provider::TIER_STARTER,
            base_provider::get_tier_for_count(base_provider::THRESHOLD_PROFESSIONAL - 1)
        );
        $this->assertSame(
            base_provider::TIER_PROFESSIONAL,
            base_provider::get_tier_for_count(base_provider::THRESHOLD_PROFESSIONAL)
        );
        $this->assertSame(
            base_provider::TIER_PROFESSIONAL,
            base_provider::get_tier_for_count(base_provider::THRESHOLD_ENTERPRISE - 1)
        );
        $this->assertSame(
            base_provider::TIER_ENTERPRISE,
            base_provider::get_tier_for_count(base_provider::THRESHOLD_ENTERPRISE)
        );
    }

    /**
     * Tier ranks ascend with tier and cover exactly the four known tiers.
     *
     * @return void
     */
    public function test_get_tier_rank_and_get_tiers(): void {
        $this->assertSame(0, base_provider::get_tier_rank(base_provider::TIER_COMMUNITY));
        $this->assertSame(1, base_provider::get_tier_rank(base_provider::TIER_STARTER));
        $this->assertSame(2, base_provider::get_tier_rank(base_provider::TIER_PROFESSIONAL));
        $this->assertSame(3, base_provider::get_tier_rank(base_provider::TIER_ENTERPRISE));

        // An unknown tier ranks as the lowest.
        $this->assertSame(0, base_provider::get_tier_rank('not_a_tier'));

        // Every tier appears exactly once, in ascending rank order; get_tiers() is the source.
        $tiers = base_provider::get_tiers();
        $this->assertSame([
            base_provider::TIER_COMMUNITY,
            base_provider::TIER_STARTER,
            base_provider::TIER_PROFESSIONAL,
            base_provider::TIER_ENTERPRISE,
        ], $tiers);
    }
}
