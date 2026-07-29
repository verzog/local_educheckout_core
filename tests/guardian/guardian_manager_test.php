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
 * Unit tests for the EducheckoutSMS Platform guardian manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\guardian;

/**
 * Tests guardian-to-learner link storage and lookups.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\guardian\guardian_manager
 */
final class guardian_manager_test extends \advanced_testcase {
    /** @var \stdClass The guardian user. */
    private $guardian;

    /** @var \stdClass The learner user. */
    private $learner;

    /**
     * Resets the database and creates a guardian and a learner before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->guardian = $this->getDataGenerator()->create_user();
        $this->learner  = $this->getDataGenerator()->create_user();
    }

    /**
     * link() records the relationship and is readable back.
     *
     * @return void
     */
    public function test_link_and_get(): void {
        global $USER;

        $id = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id, 'parent');

        $link = guardian_manager::get($id);
        $this->assertNotNull($link);
        $this->assertEquals($this->guardian->id, (int) $link->guardianid);
        $this->assertEquals($this->learner->id, (int) $link->learnerid);
        $this->assertSame('parent', $link->relationship);
        $this->assertEquals($USER->id, (int) $link->usermodified);
    }

    /**
     * A user cannot be linked as their own guardian.
     *
     * @return void
     */
    public function test_self_link_refused(): void {
        $this->assertSame(0, guardian_manager::link((int) $this->learner->id, (int) $this->learner->id));
        $this->assertEmpty(guardian_manager::get_all());
    }

    /**
     * Re-linking the same pair updates the row rather than duplicating it.
     *
     * @return void
     */
    public function test_relink_updates_in_place(): void {
        $first = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id, 'parent');
        $second = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id, 'carer');

        $this->assertSame($first, $second);
        $this->assertCount(1, guardian_manager::get_all());
        $this->assertSame('carer', guardian_manager::get($first)->relationship);
    }

    /**
     * Directional lookups resolve wards and guardians.
     *
     * @return void
     */
    public function test_directional_lookups(): void {
        $otherlearner = $this->getDataGenerator()->create_user();
        guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);
        guardian_manager::link((int) $this->guardian->id, (int) $otherlearner->id);

        $this->assertCount(2, guardian_manager::get_wards((int) $this->guardian->id));
        $this->assertCount(1, guardian_manager::get_guardians((int) $this->learner->id));
        $this->assertTrue(
            guardian_manager::is_guardian_of((int) $this->guardian->id, (int) $this->learner->id)
        );
        $this->assertFalse(
            guardian_manager::is_guardian_of((int) $this->learner->id, (int) $this->guardian->id)
        );
    }

    /**
     * get_ward_users() returns the linked learners' user records, name-ordered.
     *
     * @return void
     */
    public function test_get_ward_users(): void {
        $zeb = $this->getDataGenerator()->create_user(['firstname' => 'Zeb', 'lastname' => 'Ash']);
        $amy = $this->getDataGenerator()->create_user(['firstname' => 'Amy', 'lastname' => 'Bee']);
        guardian_manager::link((int) $this->guardian->id, (int) $zeb->id);
        guardian_manager::link((int) $this->guardian->id, (int) $amy->id);

        $wards = guardian_manager::get_ward_users((int) $this->guardian->id);

        // Keyed by user id, ordered by lastname then firstname (Ash before Bee).
        // array_keys() yields ints, so compare against int-cast ids.
        $this->assertSame([(int) $zeb->id, (int) $amy->id], array_keys($wards));
        $this->assertSame('Zeb Ash', fullname($wards[$zeb->id]));
        $this->assertEmpty(guardian_manager::get_ward_users((int) $this->learner->id));
    }

    /**
     * get_guardian_users() returns the linked guardians' user records, name-ordered.
     *
     * @return void
     */
    public function test_get_guardian_users(): void {
        $zeb = $this->getDataGenerator()->create_user(['firstname' => 'Zeb', 'lastname' => 'Ash']);
        $amy = $this->getDataGenerator()->create_user(['firstname' => 'Amy', 'lastname' => 'Bee']);
        guardian_manager::link((int) $zeb->id, (int) $this->learner->id);
        guardian_manager::link((int) $amy->id, (int) $this->learner->id);

        $guardians = guardian_manager::get_guardian_users((int) $this->learner->id);

        // Keyed by user id, ordered by lastname then firstname (Ash before Bee).
        // array_keys() yields ints, so compare against int-cast ids.
        $this->assertSame([(int) $zeb->id, (int) $amy->id], array_keys($guardians));
        $this->assertSame('Zeb Ash', fullname($guardians[$zeb->id]));
        $this->assertEmpty(guardian_manager::get_guardian_users((int) $this->guardian->id));
    }

    /**
     * revoke_for_learner() removes the learner's own link, but not another's.
     *
     * @return void
     */
    public function test_revoke_for_learner_is_scoped(): void {
        $id = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);

        // A different learner cannot revoke a link that is not about them.
        $other = $this->getDataGenerator()->create_user();
        $this->assertFalse(guardian_manager::revoke_for_learner($id, (int) $other->id));
        $this->assertNotNull(guardian_manager::get($id));

        // The learner the link concerns can revoke it.
        $this->assertTrue(guardian_manager::revoke_for_learner($id, (int) $this->learner->id));
        $this->assertNull(guardian_manager::get($id));

        // A second revoke of the now-gone link reports nothing removed.
        $this->assertFalse(guardian_manager::revoke_for_learner($id, (int) $this->learner->id));
    }

    /**
     * A new link is granted by default, but pending when consent is required.
     *
     * @return void
     */
    public function test_link_consent_status(): void {
        $granted = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);
        $this->assertSame(
            guardian_manager::CONSENT_GRANTED,
            guardian_manager::get($granted)->consentstatus
        );

        set_config('guardian_consent_required', 1, 'local_educheckoutsms_core');
        $other = $this->getDataGenerator()->create_user();
        $pending = guardian_manager::link((int) $this->guardian->id, (int) $other->id);
        $this->assertSame(
            guardian_manager::CONSENT_PENDING,
            guardian_manager::get($pending)->consentstatus
        );
    }

    /**
     * A pending link withholds guardian access until the learner grants it.
     *
     * @return void
     */
    public function test_pending_link_withholds_access(): void {
        set_config('guardian_consent_required', 1, 'local_educheckoutsms_core');
        $id = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);

        // While pending, the guardian sees nothing...
        $this->assertFalse(
            guardian_manager::is_guardian_of((int) $this->guardian->id, (int) $this->learner->id)
        );
        $this->assertEmpty(guardian_manager::get_wards((int) $this->guardian->id));
        $this->assertEmpty(guardian_manager::get_ward_users((int) $this->guardian->id));
        $this->assertEmpty(guardian_manager::get_guardian_users((int) $this->learner->id));
        // ...but the learner still sees the request to act on it.
        $this->assertCount(1, guardian_manager::get_guardians((int) $this->learner->id));

        // Once granted, access is opened.
        $this->assertTrue(guardian_manager::grant_consent($id, (int) $this->learner->id));
        $this->assertTrue(
            guardian_manager::is_guardian_of((int) $this->guardian->id, (int) $this->learner->id)
        );
        $this->assertCount(1, guardian_manager::get_ward_users((int) $this->guardian->id));
    }

    /**
     * grant_consent() only lets the learner the link concerns approve it.
     *
     * @return void
     */
    public function test_grant_consent_is_scoped(): void {
        set_config('guardian_consent_required', 1, 'local_educheckoutsms_core');
        $id = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);

        $other = $this->getDataGenerator()->create_user();
        $this->assertFalse(guardian_manager::grant_consent($id, (int) $other->id));
        $this->assertSame(guardian_manager::CONSENT_PENDING, guardian_manager::get($id)->consentstatus);

        $this->assertTrue(guardian_manager::grant_consent($id, (int) $this->learner->id));
        $this->assertSame(guardian_manager::CONSENT_GRANTED, guardian_manager::get($id)->consentstatus);
    }

    /**
     * unlink() removes the link.
     *
     * @return void
     */
    public function test_unlink(): void {
        $id = guardian_manager::link((int) $this->guardian->id, (int) $this->learner->id);

        $this->assertTrue(guardian_manager::unlink($id));
        $this->assertNull(guardian_manager::get($id));
        $this->assertFalse(
            guardian_manager::is_guardian_of((int) $this->guardian->id, (int) $this->learner->id)
        );
    }

    /**
     * is_enabled() follows the guardian kill-switch, defaulting off.
     *
     * @return void
     */
    public function test_is_enabled_kill_switch(): void {
        $this->assertFalse(guardian_manager::is_enabled());

        set_config('guardians_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(guardian_manager::is_enabled());

        set_config('guardians_enabled', 0, 'local_educheckoutsms_core');
        $this->assertFalse(guardian_manager::is_enabled());
    }
}
