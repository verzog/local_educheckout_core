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
 * Guardian-to-learner relationships for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\guardian;

/**
 * Records which learners a guardian may follow, and answers that relationship.
 *
 * Moodle has no native parent role, so a guardian is an ordinary user linked to
 * one or more learners through this manager. An admin holding manageguardians
 * creates the links; the guardian-facing portal (later) reads them to decide
 * whose fees, applications, and results a guardian may see. Only one link per
 * guardian/learner pair exists. Gated by the guardian kill-switch.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class guardian_manager {
    /** The guardian-links table. */
    const TABLE = 'local_educheckout_core_guardians';

    /**
     * Whether the guardian portal is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, the guardian-facing portal is
     * unavailable. Unset counts as off. Admin link management is unaffected.
     *
     * @return bool True when the guardian portal is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckout_core', 'guardians_enabled') === '1';
    }

    /**
     * Links a guardian to a learner, or updates the relationship if already linked.
     *
     * A user cannot be their own guardian, so a self-link is refused. The
     * guardian/learner pair is unique, so a repeat link updates the existing row
     * rather than creating a duplicate.
     *
     * @param  int         $guardianid   The guardian user id.
     * @param  int         $learnerid    The learner user id.
     * @param  string|null $relationship The relationship label, or null.
     * @return int                       The link id, or 0 if the link was refused.
     */
    public static function link(int $guardianid, int $learnerid, ?string $relationship = null): int {
        global $DB, $USER;

        if ($guardianid <= 0 || $learnerid <= 0 || $guardianid === $learnerid) {
            return 0;
        }

        $relationship = ($relationship !== null && trim($relationship) !== '') ? $relationship : null;
        $now = time();
        $existing = $DB->get_record(
            self::TABLE,
            ['guardianid' => $guardianid, 'learnerid' => $learnerid],
            '*',
            IGNORE_MISSING
        );

        if ($existing) {
            $DB->update_record(self::TABLE, (object) [
                'id'           => $existing->id,
                'relationship' => $relationship,
                'timemodified' => $now,
                'usermodified' => (int) $USER->id,
            ]);
            return (int) $existing->id;
        }

        return (int) $DB->insert_record(self::TABLE, (object) [
            'guardianid'   => $guardianid,
            'learnerid'    => $learnerid,
            'relationship' => $relationship,
            'timecreated'  => $now,
            'timemodified' => $now,
            'usermodified' => (int) $USER->id,
        ]);
    }

    /**
     * Removes a guardian link.
     *
     * @param  int  $id The link id.
     * @return bool     True if a link was removed.
     */
    public static function unlink(int $id): bool {
        global $DB;

        return $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    /**
     * Removes a guardian link on behalf of the learner it concerns.
     *
     * Scoped to the learner: a learner may revoke only a guardian that follows
     * them, never a link between other users. Returns false when the link does
     * not belong to this learner (or does not exist).
     *
     * @param  int  $id        The link id.
     * @param  int  $learnerid The learner revoking the link.
     * @return bool            True if the link was removed.
     */
    public static function revoke_for_learner(int $id, int $learnerid): bool {
        global $DB;

        if (!$DB->record_exists(self::TABLE, ['id' => $id, 'learnerid' => $learnerid])) {
            return false;
        }

        $DB->delete_records(self::TABLE, ['id' => $id, 'learnerid' => $learnerid]);

        return true;
    }

    /**
     * Returns a link by id, or null if it does not exist.
     *
     * @param  int             $id The link id.
     * @return \stdClass|null       The record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns the links for the learners a guardian follows.
     *
     * @param  int   $guardianid The guardian user id.
     * @return array             Link records keyed by id.
     */
    public static function get_wards(int $guardianid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['guardianid' => $guardianid], 'timecreated ASC');
    }

    /**
     * Returns the learner user records a guardian follows, ordered by name.
     *
     * Selects the full name fields so fullname() renders without the missing
     * phonetic/alternate-name notice (CLAUDE.md §5.1).
     *
     * @param  int   $guardianid The guardian user id.
     * @return array             Learner user records keyed by id.
     */
    public static function get_ward_users(int $guardianid): array {
        global $DB;

        $namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
        $sql = "SELECT u.id{$namefields}
                  FROM {local_educheckout_core_guardians} g
                  JOIN {user} u ON u.id = g.learnerid
                 WHERE g.guardianid = :guardianid
              ORDER BY u.lastname, u.firstname";

        return $DB->get_records_sql($sql, ['guardianid' => $guardianid]);
    }

    /**
     * Returns the links for the guardians of a learner.
     *
     * @param  int   $learnerid The learner user id.
     * @return array            Link records keyed by id.
     */
    public static function get_guardians(int $learnerid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['learnerid' => $learnerid], 'timecreated ASC');
    }

    /**
     * Returns the guardian user records that follow a learner, ordered by name.
     *
     * Selects full user records (u.*) so each can be passed straight to
     * fullname() and to message_send() — which needs fields like auth,
     * suspended, deleted, and emailstop — without triggering a re-hydration
     * warning. Used to fan out guardian alerts about a learner.
     *
     * @param  int   $learnerid The learner user id.
     * @return array            Guardian user records keyed by id.
     */
    public static function get_guardian_users(int $learnerid): array {
        global $DB;

        $sql = "SELECT u.*
                  FROM {local_educheckout_core_guardians} g
                  JOIN {user} u ON u.id = g.guardianid
                 WHERE g.learnerid = :learnerid
              ORDER BY u.lastname, u.firstname";

        return $DB->get_records_sql($sql, ['learnerid' => $learnerid]);
    }

    /**
     * Whether a guardian is linked to a learner.
     *
     * @param  int  $guardianid The guardian user id.
     * @param  int  $learnerid  The learner user id.
     * @return bool             True when a link exists.
     */
    public static function is_guardian_of(int $guardianid, int $learnerid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, ['guardianid' => $guardianid, 'learnerid' => $learnerid]);
    }

    /**
     * Returns every guardian link, newest first (for the admin list).
     *
     * @return array Link records keyed by id.
     */
    public static function get_all(): array {
        global $DB;

        return $DB->get_records(self::TABLE, null, 'timecreated DESC');
    }
}
