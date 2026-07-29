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
 * Unit tests for the EducheckoutSMS Platform nightly enrolment-count task.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\task;

use local_educheckoutsms_core\base_provider;
use local_educheckoutsms_core\pathway_registry;

/**
 * Tests for the count_enrolments scheduled task.
 *
 * No pathway plugins are installed in the test environment, so the task
 * counts zero active enrolments and lands on the community tier with no
 * overage. These tests pin that baseline plus the grace-period reset path.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\task\count_enrolments
 */
final class count_enrolments_test extends \advanced_testcase {
    /**
     * Resets the database and the registry's static caches before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        pathway_registry::reset_cache();
    }

    /**
     * Runs the task, swallowing its mtrace output.
     *
     * @return void
     */
    private function run_task(): void {
        ob_start();
        (new count_enrolments())->execute();
        ob_get_clean();
    }

    /**
     * Skips the test when any active pathway is present.
     *
     * The zero-count baseline only holds when no pathway plugin is installed
     * and licensed; with an active pathway the task writes real counts.
     *
     * @return void
     */
    private function require_no_active_pathways(): void {
        pathway_registry::reset_cache();

        if (!empty(pathway_registry::get_active_pathways())) {
            $this->markTestSkipped('Active EducheckoutSMS pathways are present; the zero-count baseline does not apply.');
        }
    }

    /**
     * With no active pathways the task records a zero count on the community tier.
     *
     * @return void
     */
    public function test_execute_baseline(): void {
        $this->require_no_active_pathways();

        $this->run_task();

        $this->assertEquals(0, (int) get_config('local_educheckoutsms_core', 'active_enrolment_count'));
        $this->assertEquals(
            base_provider::TIER_COMMUNITY,
            get_config('local_educheckoutsms_core', 'current_tier')
        );
        $this->assertEquals(0, (int) get_config('local_educheckoutsms_core', 'tier_overage'));
        $this->assertEquals(0, (int) get_config('local_educheckoutsms_core', 'grace_period_expired'));
        $this->assertGreaterThan(0, (int) get_config('local_educheckoutsms_core', 'last_count_time'));
        $this->assertSame('[]', get_config('local_educheckoutsms_core', 'last_count_by_pathway'));
    }

    /**
     * A stale grace period is cleared once the site is back within its tier.
     *
     * @return void
     */
    public function test_execute_clears_stale_grace_period(): void {
        $this->require_no_active_pathways();

        set_config('grace_period_start', time() - 100, 'local_educheckoutsms_core');
        set_config('grace_period_expired', 1, 'local_educheckoutsms_core');

        $this->run_task();

        $this->assertEquals(0, (int) get_config('local_educheckoutsms_core', 'grace_period_start'));
        $this->assertEquals(0, (int) get_config('local_educheckoutsms_core', 'tier_overage'));
        $this->assertEquals(0, (int) get_config('local_educheckoutsms_core', 'grace_period_expired'));
    }

    /**
     * The kill-switch halts the task before it writes any result config.
     *
     * @return void
     */
    public function test_execute_respects_kill_switch(): void {
        set_config('enable_enrolment_count', 0, 'local_educheckoutsms_core');

        $this->run_task();

        // A disabled task returns early, so none of its result keys are written.
        $this->assertFalse(get_config('local_educheckoutsms_core', 'last_count_time'));
        $this->assertFalse(get_config('local_educheckoutsms_core', 'active_enrolment_count'));
        $this->assertFalse(get_config('local_educheckoutsms_core', 'current_tier'));
    }

    /**
     * With the switch left at its default, the task runs and records a count.
     *
     * @return void
     */
    public function test_execute_runs_when_switch_enabled(): void {
        $this->require_no_active_pathways();

        set_config('enable_enrolment_count', 1, 'local_educheckoutsms_core');

        $this->run_task();

        $this->assertGreaterThan(0, (int) get_config('local_educheckoutsms_core', 'last_count_time'));
    }
}
