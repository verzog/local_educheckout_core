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
 * Unit tests for the EducheckoutSMS Platform pathway registry.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for the pathway registry.
 *
 * The four pathway plugins (vet, he, membership, shortcourses) are not
 * installed in the test environment, so the registry's "installed" and
 * "active" views are expected to be empty. These tests pin that baseline
 * along with the catalogue and lookup behaviour that does not depend on the
 * pathway plugins being present.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\pathway_registry
 */
final class pathway_registry_test extends \advanced_testcase {
    /** Machine names of the four canonical pathways. */
    private const KNOWN = ['vet', 'he', 'membership', 'shortcourses'];

    /**
     * Clears the registry's static caches before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        pathway_registry::reset_cache();
    }

    /**
     * The catalogue lists exactly the four canonical pathways.
     *
     * @return void
     */
    public function test_known_pathways(): void {
        $this->assertEqualsCanonicalizing(
            self::KNOWN,
            array_keys(pathway_registry::get_all_known_pathways())
        );

        foreach (self::KNOWN as $name) {
            $this->assertTrue(pathway_registry::is_known($name));
        }

        $this->assertFalse(pathway_registry::is_known('does_not_exist'));
    }

    /**
     * get_provider() returns a class name for a known pathway and null otherwise.
     *
     * @return void
     */
    public function test_get_provider(): void {
        $provider = pathway_registry::get_provider('vet');
        $this->assertNotNull($provider);
        $this->assertStringContainsString('pathway_provider', $provider);

        $this->assertNull(pathway_registry::get_provider('does_not_exist'));
    }

    /**
     * With no pathway plugins installed, the installed and active views are empty.
     *
     * @return void
     */
    public function test_no_pathways_installed_or_active(): void {
        if ($this->pathway_plugins_present()) {
            $this->markTestSkipped('EducheckoutSMS pathway plugins are installed in this environment.');
        }

        $this->assertSame([], pathway_registry::get_installed_pathways());
        $this->assertSame([], pathway_registry::get_active_pathways());

        foreach (self::KNOWN as $name) {
            $this->assertFalse(pathway_registry::is_installed($name));
            $this->assertFalse(pathway_registry::is_active($name));
        }

        $this->assertSame(0, pathway_registry::get_total_active_enrolments());
    }

    /**
     * get_registry_status() reports every known pathway as inactive.
     *
     * @return void
     */
    public function test_registry_status(): void {
        $status = pathway_registry::get_registry_status();

        $this->assertCount(count(self::KNOWN), $status);
        $this->assertEqualsCanonicalizing(self::KNOWN, array_column($status, 'name'));

        foreach ($status as $entry) {
            // A pathway is active exactly when it is installed and licensed.
            // This invariant holds whether or not pathway plugins are present.
            $this->assertSame($entry['installed'] && $entry['licensed'], $entry['active']);
        }
    }

    /**
     * Returns true if any EducheckoutSMS pathway plugin is installed in this checkout.
     *
     * @return bool
     */
    private function pathway_plugins_present(): bool {
        foreach (pathway_registry::get_all_known_pathways() as $class) {
            if (class_exists($class)) {
                return true;
            }
        }

        return false;
    }
}
