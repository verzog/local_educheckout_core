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
 * Applies settled payments to a student's outstanding charges.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Allocates a settled fee payment across a student's outstanding charges.
 *
 * Allocation is first-in-first-out: the payment pays down the charges with the
 * earliest due date first, splitting across several when needed and leaving a
 * charge partly paid if the payment does not cover it in full. It is idempotent
 * — a redelivered settlement finds the payment already allocated and does
 * nothing — and serialised per student with a lock, so two settlements for the
 * same learner cannot both consume the same outstanding balance. Any amount
 * left after every charge is covered simply stays unallocated (a credit).
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class allocator {
    /** Lock factory type used to serialise allocation per student. */
    const LOCK_TYPE = 'local_educheckoutsms_core_fee_alloc';

    /** Seconds to wait for the allocation lock before giving up. */
    const LOCK_TIMEOUT = 10;

    /**
     * Allocates a settled fee payment to the buyer's outstanding charges.
     *
     * Only a paid payment whose purpose is a fee is allocated. Never throws —
     * a failure returns 0.0 and is logged, so it cannot turn a recorded
     * settlement into a Stripe retry.
     *
     * @param  int   $paymentid The settled fee payment id.
     * @return float            The total amount allocated.
     */
    public static function allocate_payment(int $paymentid): float {
        $payment = payment_manager::get($paymentid);
        if (
            !$payment
            || $payment->status !== payment_manager::STATUS_PAID
            || $payment->purpose !== payment_manager::PURPOSE_FEE
        ) {
            return 0.0;
        }

        // Idempotent: a redelivered settlement must not allocate twice.
        if (self::has_allocations($paymentid)) {
            return self::allocated_total($paymentid);
        }

        $lock = self::acquire_user_lock((int) $payment->userid);
        if (!$lock) {
            // Left unallocated for now; the reconcile scheduled task retries any
            // paid fee payment that has no allocation, so a transient lock miss
            // is not permanent.
            debugging(
                'local_educheckoutsms_core: could not acquire fee allocation lock for payment ' . $paymentid,
                DEBUG_DEVELOPER
            );
            return 0.0;
        }

        try {
            // Re-check under the lock in case a concurrent settlement allocated.
            if (self::has_allocations($paymentid)) {
                return self::allocated_total($paymentid);
            }

            return self::apply($payment);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: fee allocation failed for payment ' . $paymentid
                    . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
            return 0.0;
        } finally {
            $lock->release();
        }
    }

    /**
     * Applies a payment directly to one specific charge.
     *
     * Used by the offline "record payment" action, where an administrator
     * settles a single named charge rather than paying down the balance in due
     * order. Records the allocation and marks the charge paid once covered.
     *
     * @param  int   $paymentid The paying transaction id.
     * @param  int   $chargeid  The charge to apply the payment to.
     * @param  float $amount    The amount to apply.
     * @return void
     */
    public static function allocate_to_charge(int $paymentid, int $chargeid, float $amount): void {
        global $DB;

        $DB->insert_record(charge_manager::ALLOCATION_TABLE, (object) [
            'paymentid'   => $paymentid,
            'chargeid'    => $chargeid,
            'amount'      => round($amount, 2),
            'timecreated' => time(),
        ]);
        charge_manager::mark_paid_if_covered($chargeid);
    }

    /**
     * Returns the allocation rows recorded for a payment.
     *
     * @param  int   $paymentid The payment id.
     * @return array            Allocation records keyed by id.
     */
    public static function allocations_for_payment(int $paymentid): array {
        global $DB;

        return $DB->get_records(charge_manager::ALLOCATION_TABLE, ['paymentid' => $paymentid]);
    }

    /**
     * Whether the student has a settled fee payment not yet applied to charges.
     *
     * A paid fee payment with no allocation rows is money that has arrived but
     * has not been applied yet — allocation ran late, missed its lock, or is
     * waiting for the reconcile task. Until it is applied the student's charge
     * balance still reads as outstanding even though the money is in, so a fee
     * checkout must treat this as a payment in progress and refuse a second one.
     *
     * @param  int  $userid The student id.
     * @return bool         True when a paid-but-unallocated fee payment exists.
     */
    public static function has_unallocated_paid_fee_payment(int $userid): bool {
        global $DB;

        $sql = "SELECT 1
                  FROM {" . payment_manager::TABLE . "} p
                 WHERE p.userid = :userid
                   AND p.purpose = :purpose
                   AND p.status = :status
                   AND NOT EXISTS (
                           SELECT 1
                             FROM {" . charge_manager::ALLOCATION_TABLE . "} a
                            WHERE a.paymentid = p.id)";

        return $DB->record_exists_sql($sql, [
            'userid'  => $userid,
            'purpose' => payment_manager::PURPOSE_FEE,
            'status'  => payment_manager::STATUS_PAID,
        ]);
    }

    /**
     * Applies the payment across outstanding charges as one transaction.
     *
     * @param  \stdClass $payment The settled fee payment record.
     * @return float              The total amount allocated.
     */
    private static function apply(\stdClass $payment): float {
        global $DB;

        $remaining = round((float) $payment->amount, 2);
        $allocated = 0.0;
        $now = time();

        $transaction = $DB->start_delegated_transaction();
        try {
            foreach (charge_manager::get_outstanding_for_user((int) $payment->userid) as $charge) {
                if ($remaining <= 0.0) {
                    break;
                }
                $owing = charge_manager::outstanding_amount($charge);
                if ($owing <= 0.0) {
                    continue;
                }
                $apply = round(min($remaining, $owing), 2);

                // Security-lint: ignore P1 (one allocation row per covered charge; bounded by the user's outstanding charges).
                $DB->insert_record(charge_manager::ALLOCATION_TABLE, (object) [
                    'paymentid'   => (int) $payment->id,
                    'chargeid'    => (int) $charge->id,
                    'amount'      => $apply,
                    'timecreated' => $now,
                ]);
                // Covered charges flip to paid; a partial one stays outstanding.
                charge_manager::mark_paid_if_covered((int) $charge->id);

                $remaining = round($remaining - $apply, 2);
                $allocated = round($allocated + $apply, 2);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        return $allocated;
    }

    /**
     * Whether any allocation has been recorded for a payment.
     *
     * @param  int  $paymentid The payment id.
     * @return bool            True when the payment is already allocated.
     */
    private static function has_allocations(int $paymentid): bool {
        global $DB;

        return $DB->record_exists(charge_manager::ALLOCATION_TABLE, ['paymentid' => $paymentid]);
    }

    /**
     * Returns the total allocated from a payment.
     *
     * @param  int   $paymentid The payment id.
     * @return float            The sum of allocations, rounded to 2 decimal places.
     */
    private static function allocated_total(int $paymentid): float {
        global $DB;

        $sum = $DB->get_field_sql(
            'SELECT SUM(amount) FROM {' . charge_manager::ALLOCATION_TABLE . '} WHERE paymentid = :paymentid',
            ['paymentid' => $paymentid]
        );

        return round((float) $sum, 2);
    }

    /**
     * Removes a payment's allocations and reopens any charge left uncovered.
     *
     * Used when a fee payment is refunded: the money is returned, so its
     * allocations are deleted and any charge that was marked paid solely because
     * of them returns to outstanding, restoring the student's balance. Serialised
     * per student with the same lock as allocation, so it cannot race a
     * concurrent settlement.
     *
     * @param  int  $paymentid The refunded fee payment id.
     * @return void
     */
    public static function deallocate_payment(int $paymentid): void {
        global $DB;

        $payment = payment_manager::get($paymentid);
        if (!$payment || $payment->purpose !== payment_manager::PURPOSE_FEE) {
            return;
        }
        if (!self::has_allocations($paymentid)) {
            return;
        }

        $lock = self::acquire_user_lock((int) $payment->userid);
        if (!$lock) {
            debugging(
                'local_educheckoutsms_core: could not acquire fee allocation lock to reverse payment ' . $paymentid,
                DEBUG_DEVELOPER
            );
            return;
        }

        try {
            $chargeids = [];
            foreach (self::allocations_for_payment($paymentid) as $allocation) {
                $chargeids[(int) $allocation->chargeid] = (int) $allocation->chargeid;
            }

            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->delete_records(charge_manager::ALLOCATION_TABLE, ['paymentid' => $paymentid]);
                foreach ($chargeids as $chargeid) {
                    charge_manager::reopen_if_uncovered($chargeid);
                }

                \local_educheckoutsms_core\event\payment_deallocated::create([
                    'context'       => \context_system::instance(),
                    'objectid'      => $paymentid,
                    'relateduserid' => (int) $payment->userid,
                ])->trigger();
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: fee deallocation failed for payment ' . $paymentid
                    . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * Acquires the per-student allocation lock.
     *
     * Exposed so the offline charge actions on the accounts page serialise
     * against the allocator using the same lock resource.
     *
     * @param  int                  $userid The student id.
     * @return \core\lock\lock|bool         The held lock, or false if not taken.
     */
    public static function acquire_user_lock(int $userid) {
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);

        return $factory->get_lock('user_' . $userid, self::LOCK_TIMEOUT);
    }
}
