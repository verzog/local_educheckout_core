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
 * Account-adjustment rules — discounts, scholarships, and fines.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

/**
 * Stores account-adjustment rules and finds the ones matching a charge.
 *
 * A rule is a saved instruction: reduce a charge (discount / scholarship) or
 * raise a late fee against one (fine), by a percentage of the charge or a fixed
 * amount, optionally scoped to a course and pathway (null means "any"). The
 * managers that apply the rules (see adjustment_manager) read them through
 * get_matching(); this class is storage and lookup only.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class adjustment_rule_manager {
    /** The adjustment rules table. */
    const TABLE = 'local_educheckoutsms_core_adjustrules';

    /** Reduces a charge at assessment. */
    const TYPE_DISCOUNT = 'discount';

    /** Reduces a charge at assessment; distinguished for reporting. */
    const TYPE_SCHOLARSHIP = 'scholarship';

    /** Raises a late fee against an overdue charge. */
    const TYPE_FINE = 'fine';

    /** Value is a percentage of the charge amount. */
    const METHOD_PERCENT = 'percent';

    /** Value is a fixed amount in the site currency. */
    const METHOD_FIXED = 'fixed';

    /**
     * Inserts or updates an adjustment rule and returns its id.
     *
     * @param  \stdClass $record The rule fields.
     * @return int               The saved rule id.
     */
    public static function save(\stdClass $record): int {
        global $DB, $USER;

        $now = time();
        $record->timemodified = $now;
        $record->usermodified = (int) $USER->id;

        if (empty($record->id)) {
            $record->timecreated = $now;
            return (int) $DB->insert_record(self::TABLE, $record);
        }

        $DB->update_record(self::TABLE, $record);

        return (int) $record->id;
    }

    /**
     * Returns an adjustment rule by id, or null if it does not exist.
     *
     * @param  int             $id The rule id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns all adjustment rules, ordered by name.
     *
     * @return array Rule records keyed by id.
     */
    public static function get_all(): array {
        global $DB;

        return $DB->get_records(self::TABLE, null, 'name ASC');
    }

    /**
     * Deletes an adjustment rule. Adjustments it already applied are unaffected.
     *
     * @param  int  $id The rule id.
     * @return void
     */
    public static function delete(int $id): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['id' => $id]);

        \local_educheckoutsms_core\event\adjustment_rule_deleted::create([
            'context'  => \context_system::instance(),
            'objectid' => $id,
        ])->trigger();
    }

    /**
     * Returns the enabled rules of a type that match a course and pathway.
     *
     * A rule matches when it is enabled, of the given type, and its course and
     * pathway are either unset (any) or equal to the charge's. A charge with no
     * pathway matches only any-pathway rules.
     *
     * @param  string      $type     The rule type (see TYPE_* constants).
     * @param  int|null    $courseid The charge's course, or null.
     * @param  string|null $pathway  The charge's pathway, or null.
     * @return array                  Matching rule records keyed by id, id order.
     */
    public static function get_matching(string $type, ?int $courseid, ?string $pathway): array {
        global $DB;

        $select = 'type = :type AND enabled = 1';
        $params = ['type' => $type];

        if ($courseid !== null) {
            $select .= ' AND (courseid IS NULL OR courseid = :courseid)';
            $params['courseid'] = $courseid;
        } else {
            $select .= ' AND courseid IS NULL';
        }

        if ($pathway !== null && $pathway !== '') {
            $select .= ' AND (pathway IS NULL OR pathway = :pathway)';
            $params['pathway'] = $pathway;
        } else {
            $select .= ' AND pathway IS NULL';
        }

        return $DB->get_records_select(self::TABLE, $select, $params, 'id ASC');
    }
}
