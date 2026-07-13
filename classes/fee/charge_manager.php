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
 * Student fee-charge (dues) ledger for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\fee;

/**
 * Records what students owe and reports their outstanding balances.
 *
 * A charge is created outstanding and is paid down by allocating settled
 * payments to it (see allocator). A charge's paid amount is the sum of its
 * allocations, so this ledger never double-counts: the outstanding balance is
 * always the charge amount minus what has been allocated to it. Charges an
 * administrator writes off are marked waived or cancelled and drop out of the
 * balance without a payment.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class charge_manager {
    /** The charges table. */
    const TABLE = 'local_educheckout_core_charges';

    /** The allocations table (payment-to-charge). */
    const ALLOCATION_TABLE = 'local_educheckout_core_allocations';

    /** A charge awaiting payment. */
    const STATUS_OUTSTANDING = 'outstanding';

    /** A charge fully covered by allocated payments. */
    const STATUS_PAID = 'paid';

    /** A charge written off by an administrator (no payment expected). */
    const STATUS_WAIVED = 'waived';

    /** A charge cancelled by an administrator (assessed in error). */
    const STATUS_CANCELLED = 'cancelled';

    /** A charge assessed manually by an administrator. */
    const SOURCE_MANUAL = 'manual';

    /** A charge assessed automatically by a fee structure. */
    const SOURCE_FEESTRUCTURE = 'feestructure';

    /** A late-fee charge raised by a fine rule against an overdue charge. */
    const SOURCE_FINE = 'fine';

    /**
     * Whether the fees subsystem is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, no charge is auto-assessed
     * and the fee checkout is refused. Manual administration remains available
     * so a misconfiguration can be corrected. Unset counts as off.
     *
     * @return bool True when fees are enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckout_core', 'fees_enabled') === '1';
    }

    /**
     * Assesses a new charge against a student.
     *
     * @param  int         $userid      The student who owes the charge.
     * @param  float       $amount      The amount owed (must be positive).
     * @param  string      $description What the charge is for.
     * @param  array       $options     Optional pathway, courseid, duedate, source, usermodified.
     * @return \stdClass                 The created charge record.
     */
    public static function assess(
        int $userid,
        float $amount,
        string $description = '',
        array $options = []
    ): \stdClass {
        global $DB, $USER;

        $now = time();
        $record = (object) [
            'userid'       => $userid,
            'amount'       => round($amount, 2),
            'description'  => $description !== '' ? $description : null,
            'pathway'      => $options['pathway'] ?? null,
            'courseid'     => $options['courseid'] ?? null,
            'feestructureid' => $options['feestructureid'] ?? null,
            'duedate'      => $options['duedate'] ?? null,
            'status'       => self::STATUS_OUTSTANDING,
            'source'       => $options['source'] ?? self::SOURCE_MANUAL,
            'timecreated'  => $now,
            'timemodified' => $now,
            'usermodified' => $options['usermodified'] ?? (int) $USER->id,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);

        return $record;
    }

    /**
     * Reduces an outstanding charge's amount by an applied discount.
     *
     * Used when a discount or scholarship is applied at assessment. Only an
     * outstanding charge is reduced; the reduction is capped at the charge's
     * current amount. A charge reduced to nothing is waived so it leaves the
     * balance rather than lingering as a zero-value charge. Returns the actual
     * amount removed (0.0 if nothing was reduced).
     *
     * @param  int   $chargeid  The charge to reduce.
     * @param  float $reduction The amount to remove.
     * @return float            The reduction actually applied.
     */
    public static function reduce(int $chargeid, float $reduction): float {
        global $DB, $USER;

        $charge = self::get($chargeid);
        if (!$charge || $charge->status !== self::STATUS_OUTSTANDING) {
            return 0.0;
        }

        $applied = round(min(max($reduction, 0.0), (float) $charge->amount), 2);
        if ($applied <= 0.0) {
            return 0.0;
        }

        $newamount = round((float) $charge->amount - $applied, 2);
        if ($newamount <= 0.0) {
            // Fully discounted; waive it so it drops out of the balance.
            self::waive($chargeid);

            return $applied;
        }

        $DB->update_record(self::TABLE, (object) [
            'id'           => $chargeid,
            'amount'       => $newamount,
            'timemodified' => time(),
            'usermodified' => (int) $USER->id,
        ]);

        return $applied;
    }

    /**
     * Marks an outstanding charge as waived (written off, no payment expected).
     *
     * @param  int  $chargeid The charge id.
     * @return bool           True if the charge moved to waived.
     */
    public static function waive(int $chargeid): bool {
        return self::set_status($chargeid, self::STATUS_WAIVED);
    }

    /**
     * Marks an outstanding charge as cancelled (assessed in error).
     *
     * @param  int  $chargeid The charge id.
     * @return bool           True if the charge moved to cancelled.
     */
    public static function cancel(int $chargeid): bool {
        return self::set_status($chargeid, self::STATUS_CANCELLED);
    }

    /**
     * Marks a charge paid once it is fully covered by allocations.
     *
     * Called by the allocator after applying a payment. Only an outstanding
     * charge whose allocated total has reached its amount becomes paid, so a
     * partial payment leaves it outstanding for the remainder.
     *
     * @param  int  $chargeid The charge id.
     * @return bool           True if the charge moved to paid.
     */
    public static function mark_paid_if_covered(int $chargeid): bool {
        $charge = self::get($chargeid);
        if (!$charge || $charge->status !== self::STATUS_OUTSTANDING) {
            return false;
        }
        if (self::allocated($chargeid) + 0.0001 < (float) $charge->amount) {
            return false;
        }

        return self::set_status($chargeid, self::STATUS_PAID);
    }

    /**
     * Reopens a paid charge that is no longer fully covered.
     *
     * Called when allocations are removed (for example after a fee payment is
     * refunded): a charge previously marked paid whose remaining allocations no
     * longer cover it returns to outstanding, so the balance reflects the money
     * that was returned. A charge still fully covered by other allocations, or
     * one that was waived or cancelled, is left as it is.
     *
     * @param  int  $chargeid The charge id.
     * @return bool           True if the charge was reopened.
     */
    public static function reopen_if_uncovered(int $chargeid): bool {
        global $DB, $USER;

        $charge = self::get($chargeid);
        if (!$charge || $charge->status !== self::STATUS_PAID) {
            return false;
        }
        if (self::allocated($chargeid) + 0.0001 >= (float) $charge->amount) {
            // Still covered by other allocations; leave it paid.
            return false;
        }

        $DB->update_record(self::TABLE, (object) [
            'id'           => $chargeid,
            'status'       => self::STATUS_OUTSTANDING,
            'timemodified' => time(),
            'usermodified' => (int) $USER->id,
        ]);

        return true;
    }

    /**
     * Returns a charge by id, or null if it does not exist.
     *
     * @param  int             $chargeid The charge id.
     * @return \stdClass|null             The record, or null.
     */
    public static function get(int $chargeid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $chargeid], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns a student's charges, newest first.
     *
     * @param  int   $userid The student id.
     * @return array          Charge records keyed by id, newest first.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC');
    }

    /**
     * Whether a fee structure has already assessed a charge for this enrolment.
     *
     * Keeps enrolment auto-assessment idempotent: a re-enrolment must not charge
     * the same structure again for the same student and course.
     *
     * @param  int  $userid         The student id.
     * @param  int  $courseid       The course id.
     * @param  int  $feestructureid The fee structure id.
     * @return bool                 True when such a charge already exists.
     */
    public static function structure_charge_exists(int $userid, int $courseid, int $feestructureid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, [
            'userid'         => $userid,
            'courseid'       => $courseid,
            'feestructureid' => $feestructureid,
        ]);
    }

    /**
     * Returns a student's outstanding charges, oldest due first.
     *
     * Ordered for first-in-first-out allocation: a charge with an earlier due
     * date is paid down first, and a charge without a due date sorts after
     * dated ones (its due date is treated as the far future). Ties break by id.
     *
     * @param  int   $userid The student id.
     * @return array          Outstanding charge records keyed by id, oldest due first.
     */
    public static function get_outstanding_for_user(int $userid): array {
        global $DB;

        $sql = "SELECT *
                  FROM {" . self::TABLE . "}
                 WHERE userid = :userid AND status = :status
              ORDER BY COALESCE(duedate, 9999999999) ASC, id ASC";

        return $DB->get_records_sql($sql, [
            'userid' => $userid,
            'status' => self::STATUS_OUTSTANDING,
        ]);
    }

    /**
     * Returns outstanding charges whose due date has passed, oldest first.
     *
     * Grouped by learner (userid) so a caller can fan out one alert per learner,
     * then by due date and id. A charge without a due date is never overdue and
     * is excluded. Capped by $limit so a large backlog cannot starve cron.
     *
     * @param  int   $limit The maximum number of charges to return (0 = no cap).
     * @return array         Overdue charge records keyed by id.
     */
    public static function get_overdue(int $limit = 0): array {
        global $DB;

        $sql = "SELECT *
                  FROM {" . self::TABLE . "}
                 WHERE status = :status
                   AND duedate IS NOT NULL
                   AND duedate < :now
              ORDER BY userid ASC, duedate ASC, id ASC";

        return $DB->get_records_sql($sql, [
            'status' => self::STATUS_OUTSTANDING,
            'now'    => time(),
        ], 0, $limit);
    }

    /**
     * Returns the total amount allocated to a charge.
     *
     * @param  int   $chargeid The charge id.
     * @return float           The sum of allocations, rounded to 2 decimal places.
     */
    public static function allocated(int $chargeid): float {
        global $DB;

        $sum = $DB->get_field_sql(
            'SELECT SUM(amount) FROM {' . self::ALLOCATION_TABLE . '} WHERE chargeid = :chargeid',
            ['chargeid' => $chargeid]
        );

        return round((float) $sum, 2);
    }

    /**
     * Returns the still-owing amount of a charge.
     *
     * Zero for a waived, cancelled, or fully paid charge; otherwise the charge
     * amount minus what has been allocated to it.
     *
     * @param  \stdClass $charge The charge record.
     * @return float             The outstanding amount, rounded to 2 decimal places.
     */
    public static function outstanding_amount(\stdClass $charge): float {
        if ($charge->status !== self::STATUS_OUTSTANDING) {
            return 0.0;
        }

        return round(max(0.0, (float) $charge->amount - self::allocated((int) $charge->id)), 2);
    }

    /**
     * Returns a student's outstanding balance across all their charges.
     *
     * @param  int   $userid The student id.
     * @return float          The total outstanding, rounded to 2 decimal places.
     */
    public static function balance(int $userid): float {
        $total = 0.0;
        foreach (self::get_outstanding_for_user($userid) as $charge) {
            $total += self::outstanding_amount($charge);
        }

        return round($total, 2);
    }

    /**
     * Transitions an outstanding charge to a terminal status.
     *
     * Only an outstanding charge can change status here, so a paid or already
     * written-off charge is never regressed.
     *
     * @param  int    $chargeid The charge id.
     * @param  string $status   The target status.
     * @return bool             True if the charge was updated.
     */
    private static function set_status(int $chargeid, string $status): bool {
        global $DB, $USER;

        $charge = self::get($chargeid);
        if (!$charge || $charge->status !== self::STATUS_OUTSTANDING) {
            return false;
        }

        $DB->update_record(self::TABLE, (object) [
            'id'           => $chargeid,
            'status'       => $status,
            'timemodified' => time(),
            'usermodified' => (int) $USER->id,
        ]);

        return true;
    }
}
