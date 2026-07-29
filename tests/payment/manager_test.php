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
 * Unit tests for the EducheckoutSMS Platform payment ledger.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

/**
 * Tests for the payment ledger manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\payment\manager
 */
final class manager_test extends \advanced_testcase {
    /**
     * Resets the database and pins a known GST rate before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('gst_rate', '10', 'local_educheckoutsms_core');
    }

    /**
     * A recorded payment starts pending with GST split from the gross amount.
     *
     * @return void
     */
    public function test_record_creates_pending_payment_with_gst(): void {
        $user = $this->getDataGenerator()->create_user();

        $payment = manager::record($user->id, 110.00, 'shortcourses');

        $this->assertGreaterThan(0, $payment->id);
        $this->assertSame(manager::STATUS_PENDING, $payment->status);
        $this->assertEqualsWithDelta(110.00, (float) $payment->amount, 0.001);
        $this->assertEqualsWithDelta(10.00, (float) $payment->gst, 0.001);
        $this->assertSame('AUD', $payment->currency);
        $this->assertSame('shortcourses', $payment->pathway);

        $stored = manager::get($payment->id);
        $this->assertNotNull($stored);
        $this->assertEquals($user->id, $stored->userid);
    }

    /**
     * A payment defaults to the course purpose but can be recorded as a licence.
     *
     * @return void
     */
    public function test_record_purpose(): void {
        $user = $this->getDataGenerator()->create_user();

        $course = manager::record($user->id, 10.00, 'vet');
        $this->assertSame(manager::PURPOSE_COURSE, $course->purpose);

        $licence = manager::record(
            $user->id,
            50.00,
            'vet',
            null,
            manager::STATUS_PENDING,
            manager::PURPOSE_LICENCE
        );
        $this->assertSame(manager::PURPOSE_LICENCE, $licence->purpose);
        $this->assertSame(manager::PURPOSE_LICENCE, manager::get($licence->id)->purpose);
    }

    /**
     * The in-flight check sees only recent, matching, still-pending rows.
     *
     * @return void
     */
    public function test_has_recent_pending(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();

        // A fresh pending licence purchase for vet is in flight.
        $licence = manager::record(
            $user->id,
            50.00,
            'vet',
            null,
            manager::STATUS_PENDING,
            manager::PURPOSE_LICENCE
        );
        $this->assertTrue(manager::has_recent_pending(manager::PURPOSE_LICENCE, 'vet'));

        // A different pathway, a different purpose, or no pathway scope differ.
        $this->assertFalse(manager::has_recent_pending(manager::PURPOSE_LICENCE, 'he'));
        $this->assertFalse(manager::has_recent_pending(manager::PURPOSE_COURSE, 'vet'));
        $this->assertTrue(manager::has_recent_pending(manager::PURPOSE_LICENCE));

        // A settled row is no longer in flight.
        manager::mark_paid($licence->id, 'pi_inflight');
        $this->assertFalse(manager::has_recent_pending(manager::PURPOSE_LICENCE, 'vet'));

        // A pending row older than the in-flight window no longer blocks.
        $old = manager::record(
            $user->id,
            50.00,
            'vet',
            null,
            manager::STATUS_PENDING,
            manager::PURPOSE_LICENCE
        );
        $DB->set_field(
            manager::TABLE,
            'timecreated',
            time() - manager::INFLIGHT_SECONDS - 1,
            ['id' => $old->id]
        );
        $this->assertFalse(manager::has_recent_pending(manager::PURPOSE_LICENCE, 'vet'));
    }

    /**
     * GST is the tax component of a GST-inclusive amount, zero when unrated.
     *
     * @return void
     */
    public function test_calculate_gst(): void {
        $this->assertEqualsWithDelta(10.00, manager::calculate_gst(110.00), 0.001);
        $this->assertEqualsWithDelta(4.55, manager::calculate_gst(50.00), 0.001);

        set_config('gst_rate', '0', 'local_educheckoutsms_core');
        $this->assertSame(0.0, manager::calculate_gst(110.00));
    }

    /**
     * Marking a payment paid updates the status and attaches the Stripe id.
     *
     * @return void
     */
    public function test_mark_paid_sets_status_and_stripe_id(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 49.00);

        manager::mark_paid($payment->id, 'pi_test_123');

        $stored = manager::get($payment->id);
        $this->assertSame(manager::STATUS_PAID, $stored->status);
        $this->assertSame('pi_test_123', $stored->stripe_payment_id);
        $this->assertGreaterThanOrEqual($payment->timemodified, $stored->timemodified);
    }

    /**
     * Refund and failure transitions record the terminal status.
     *
     * @return void
     */
    public function test_refunded_and_failed_transitions(): void {
        $user = $this->getDataGenerator()->create_user();

        // A refund is only valid once a payment has settled.
        $refunded = manager::record($user->id, 20.00);
        manager::mark_paid($refunded->id);
        manager::mark_refunded($refunded->id);
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($refunded->id)->status);

        $failed = manager::record($user->id, 20.00);
        manager::mark_failed($failed->id);
        $this->assertSame(manager::STATUS_FAILED, manager::get($failed->id)->status);
    }

    /**
     * A settled payment is not regressed by a late or duplicate Stripe event.
     *
     * @return void
     */
    public function test_terminal_status_not_regressed(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 30.00);
        manager::mark_paid($payment->id, 'pi_settled');

        // A stale failure event for the same payment must be ignored.
        manager::mark_failed($payment->id);
        $this->assertSame(manager::STATUS_PAID, manager::get($payment->id)->status);

        // A refunded payment is terminal — a repeat paid event cannot revive it.
        manager::mark_refunded($payment->id);
        manager::mark_paid($payment->id);
        $this->assertSame(manager::STATUS_REFUNDED, manager::get($payment->id)->status);
    }

    /**
     * Settlement never overwrites the Stripe id first used as the lookup key.
     *
     * @return void
     */
    public function test_stripe_id_not_overwritten_on_settlement(): void {
        $user = $this->getDataGenerator()->create_user();

        // Recorded at checkout against the PaymentIntent id.
        $payment = manager::record($user->id, 40.00, null, 'pi_original');

        // Settling with a Charge id must not replace the indexed PaymentIntent id.
        manager::mark_paid($payment->id, 'ch_settlement');

        $stored = manager::get($payment->id);
        $this->assertSame(manager::STATUS_PAID, $stored->status);
        $this->assertSame('pi_original', $stored->stripe_payment_id);
        $this->assertNotNull(manager::get_by_stripe_id('pi_original'));
    }

    /**
     * GST falls back to the default rate when the setting was never saved.
     *
     * @return void
     */
    public function test_gst_defaults_when_config_unset(): void {
        unset_config('gst_rate', 'local_educheckoutsms_core');

        $this->assertEqualsWithDelta(10.00, manager::calculate_gst(110.00), 0.001);

        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 110.00);
        $this->assertEqualsWithDelta(10.00, (float) $payment->gst, 0.001);
    }

    /**
     * A payment is retrievable by its Stripe id once one is attached.
     *
     * @return void
     */
    public function test_get_by_stripe_id(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = manager::record($user->id, 15.00);
        manager::mark_paid($payment->id, 'pi_lookup_1');

        $found = manager::get_by_stripe_id('pi_lookup_1');
        $this->assertNotNull($found);
        $this->assertEquals($payment->id, $found->id);

        $this->assertNull(manager::get_by_stripe_id('pi_missing'));
        $this->assertNull(manager::get_by_stripe_id(''));
    }

    /**
     * A user's payments come back most recent first.
     *
     * @return void
     */
    public function test_get_for_user_orders_newest_first(): void {
        $user  = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();

        $first  = manager::record($user->id, 10.00);
        $second = manager::record($user->id, 20.00);
        manager::record($other->id, 30.00);

        // Make the ordering deterministic regardless of same-second inserts.
        global $DB;
        $DB->set_field(manager::TABLE, 'timecreated', 1000, ['id' => $first->id]);
        $DB->set_field(manager::TABLE, 'timecreated', 2000, ['id' => $second->id]);

        $payments = manager::get_for_user($user->id);
        $this->assertCount(2, $payments);
        $ids = array_keys($payments);
        $this->assertSame($second->id, reset($ids));
    }

    /**
     * The kill-switch reflects the payments_enabled setting.
     *
     * @return void
     */
    public function test_is_enabled_reflects_setting(): void {
        set_config('payments_enabled', '0', 'local_educheckoutsms_core');
        $this->assertFalse(manager::is_enabled());

        set_config('payments_enabled', '1', 'local_educheckoutsms_core');
        $this->assertTrue(manager::is_enabled());
    }
}
