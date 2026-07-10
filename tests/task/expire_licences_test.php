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
 * Unit tests for the EduCheckout Platform term licence expiry task.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\task;

use local_educheckout_core\licence_manager;

/**
 * Tests for the nightly expiry sweep of purchased term licences.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckout_core\task\expire_licences
 */
final class expire_licences_test extends \advanced_testcase {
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
     * Runs the sweep with output captured.
     *
     * @return void
     */
    private function run_task(): void {
        $task = new expire_licences();
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * A lapsed term licence is revoked; a future one is kept.
     *
     * @return void
     */
    public function test_lapsed_licence_revoked_future_kept(): void {
        licence_manager::license_pathway('vet', 'purchase-1', time() - MINSECS);
        licence_manager::license_pathway('he', 'purchase-2', time() + (30 * DAYSECS));

        $this->run_task();

        $this->assertFalse(licence_manager::is_pathway_licensed('vet'));
        $this->assertTrue(licence_manager::is_pathway_licensed('he'));
    }

    /**
     * A perpetual (manual) licence has no expiry and is never swept.
     *
     * @return void
     */
    public function test_perpetual_licence_kept(): void {
        licence_manager::license_pathway('membership');

        $this->run_task();

        $this->assertTrue(licence_manager::is_pathway_licensed('membership'));
    }

    /**
     * The kill-switch pauses expiry, leaving even a lapsed licence in place.
     *
     * @return void
     */
    public function test_killswitch_pauses_expiry(): void {
        set_config('enable_licence_expiry', '0', 'local_educheckout_core');
        licence_manager::license_pathway('vet', 'purchase-1', time() - MINSECS);

        $this->run_task();

        $this->assertTrue(licence_manager::is_pathway_licensed('vet'));
    }
}
