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
 * Applies account-adjustment rules to charges.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\fee;

/**
 * Applies discount, scholarship, and fine rules to a student's charges.
 *
 * Discounts and scholarships reduce a charge when it is assessed; fines raise a
 * late-fee charge against an overdue charge (run by the late-fee scheduled
 * task). Every applied adjustment is logged in the adjustments table, which both
 * keeps the audit trail and makes fine application idempotent — a charge is
 * fined at most once per rule. Gated by the fees kill-switch.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class adjustment_manager {
    /** The applied-adjustments table. */
    const TABLE = 'local_educheckout_core_adjustments';

    /**
     * Applies matching discount and scholarship rules to a new charge.
     *
     * Each rule reduces the charge by a percentage of its original amount or a
     * fixed amount; the reductions are capped so they never exceed the charge.
     * A charge reduced to nothing is waived. Every reduction is logged. Gated by
     * the fees kill-switch and safe to call once for each freshly-assessed
     * charge.
     *
     * @param  \stdClass $charge The charge just assessed.
     * @return float             The total amount reduced.
     */
    public static function apply_reductions(\stdClass $charge): float {
        if (!charge_manager::is_enabled()) {
            return 0.0;
        }

        $courseid = isset($charge->courseid) ? (int) $charge->courseid : null;
        $pathway  = $charge->pathway ?? null;

        // Discount and scholarship rules both reduce the charge; merge them in
        // id order so they apply predictably.
        $rules = adjustment_rule_manager::get_matching(
            adjustment_rule_manager::TYPE_DISCOUNT,
            $courseid,
            $pathway
        ) + adjustment_rule_manager::get_matching(
            adjustment_rule_manager::TYPE_SCHOLARSHIP,
            $courseid,
            $pathway
        );
        if (!$rules) {
            return 0.0;
        }
        ksort($rules, SORT_NUMERIC);

        $original  = (float) $charge->amount;
        $remaining = $original;
        $total     = 0.0;

        foreach ($rules as $rule) {
            if ($remaining <= 0.0) {
                break;
            }
            $applied = min(self::compute_amount($rule, $original), $remaining);
            if ($applied <= 0.0) {
                continue;
            }
            self::record((int) $charge->id, (int) $rule->id, (string) $rule->type, $applied);
            $remaining = round($remaining - $applied, 2);
            $total = round($total + $applied, 2);
        }

        if ($total > 0.0) {
            charge_manager::reduce((int) $charge->id, $total);
        }

        return $total;
    }

    /**
     * Raises any due late fees against a single overdue charge.
     *
     * For each matching fine rule not yet applied to the charge, assesses a new
     * fine charge for a percentage of the overdue amount (or a fixed amount) and
     * logs it, so the charge is fined at most once per rule. Only an outstanding
     * charge is fined.
     *
     * @param  \stdClass $charge The overdue charge.
     * @return int               The number of fines raised.
     */
    public static function apply_late_fee(\stdClass $charge): int {
        if ($charge->status !== charge_manager::STATUS_OUTSTANDING) {
            return 0;
        }

        $courseid = isset($charge->courseid) ? (int) $charge->courseid : null;
        $pathway  = $charge->pathway ?? null;
        $owing = charge_manager::outstanding_amount($charge);
        if ($owing <= 0.0) {
            return 0;
        }

        $rules = adjustment_rule_manager::get_matching(
            adjustment_rule_manager::TYPE_FINE,
            $courseid,
            $pathway
        );

        $raised = 0;
        foreach ($rules as $rule) {
            if (self::already_applied((int) $charge->id, (int) $rule->id)) {
                continue;
            }
            $fee = self::compute_amount($rule, $owing);
            if ($fee <= 0.0) {
                continue;
            }

            $fine = charge_manager::assess(
                (int) $charge->userid,
                $fee,
                get_string('adjustment_late_fee_desc', 'local_educheckout_core', (string) $rule->name),
                [
                    'pathway'      => $pathway,
                    'courseid'     => $courseid,
                    'source'       => charge_manager::SOURCE_FINE,
                    'usermodified' => 0,
                ]
            );
            unset($fine);

            // Log against the original charge so the idempotency check holds.
            self::record((int) $charge->id, (int) $rule->id, adjustment_rule_manager::TYPE_FINE, $fee);
            $raised++;
        }

        return $raised;
    }

    /**
     * Returns outstanding charges that are past their due date.
     *
     * A fine charge itself is skipped (it carries no due date), so late fees are
     * never fined again. Ordered oldest due first and capped, so a single task
     * run cannot overload cron on a large backlog.
     *
     * @param  int   $limit The maximum number of charges to return.
     * @return array         Overdue charge records keyed by id.
     */
    public static function get_overdue_charges(int $limit): array {
        global $DB;

        $select = 'status = :status AND duedate IS NOT NULL AND duedate < :now';

        return $DB->get_records_select(
            charge_manager::TABLE,
            $select,
            ['status' => charge_manager::STATUS_OUTSTANDING, 'now' => time()],
            'duedate ASC, id ASC',
            '*',
            0,
            $limit
        );
    }

    /**
     * Returns the amount an adjustment rule computes for a base amount.
     *
     * @param  \stdClass $rule The adjustment rule.
     * @param  float     $base The charge amount the rule reads against.
     * @return float           The computed amount, rounded to 2 decimal places.
     */
    private static function compute_amount(\stdClass $rule, float $base): float {
        if ($rule->method === adjustment_rule_manager::METHOD_PERCENT) {
            return round($base * (float) $rule->value / 100, 2);
        }

        return round((float) $rule->value, 2);
    }

    /**
     * Whether a rule has already been applied to a charge.
     *
     * @param  int  $chargeid The charge id.
     * @param  int  $ruleid   The rule id.
     * @return bool           True when an adjustment already links the two.
     */
    private static function already_applied(int $chargeid, int $ruleid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, ['chargeid' => $chargeid, 'ruleid' => $ruleid]);
    }

    /**
     * Logs an applied adjustment against a charge.
     *
     * @param  int    $chargeid The charge the adjustment applies to.
     * @param  int    $ruleid   The rule that raised it.
     * @param  string $type     The adjustment type (see adjustment_rule_manager).
     * @param  float  $amount   The amount reduced or charged.
     * @return void
     */
    private static function record(int $chargeid, int $ruleid, string $type, float $amount): void {
        global $DB, $USER;

        $DB->insert_record(self::TABLE, (object) [
            'chargeid'     => $chargeid,
            'ruleid'       => $ruleid,
            'type'         => $type,
            'amount'       => round($amount, 2),
            'timecreated'  => time(),
            'usermodified' => isset($USER->id) ? (int) $USER->id : 0,
        ]);
    }
}
