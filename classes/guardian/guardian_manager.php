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
 * Guardian-to-learner relationships for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\guardian;

/**
 * Records which learners a guardian may follow, and answers that relationship.
 *
 * Moodle has no native parent role, so a guardian is an ordinary user linked to
 * one or more learners through this manager. An admin holding manageguardians
 * creates the links; the guardian-facing portal (later) reads them to decide
 * whose fees, applications, and results a guardian may see. Only one link per
 * guardian/learner pair exists. Gated by the guardian kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class guardian_manager {
    /** The guardian-links table. */
    const TABLE = 'local_educheckoutsms_core_guardians';

    /** Consent granted — the guardian has access to the learner's data. */
    const CONSENT_GRANTED = 'granted';

    /** Consent pending — the link awaits the learner's approval. */
    const CONSENT_PENDING = 'pending';

    /**
     * Whether the guardian portal is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, the guardian-facing portal is
     * unavailable. Unset counts as off. Admin link management is unaffected.
     *
     * @return bool True when the guardian portal is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'guardians_enabled') === '1';
    }

    /**
     * Whether a new guardian link requires the learner's consent to activate.
     *
     * Off by default. When on, an admin-created link starts pending and gives
     * the guardian no access until the learner approves it.
     *
     * @return bool True when learner consent is required for new links.
     */
    public static function consent_required(): bool {
        return (string) get_config('local_educheckoutsms_core', 'guardian_consent_required') === '1';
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
            // A re-link keeps its existing consent state: an admin relabelling a
            // link must not silently re-grant a guardian the learner declined.
            $DB->update_record(self::TABLE, (object) [
                'id'           => $existing->id,
                'relationship' => $relationship,
                'timemodified' => $now,
                'usermodified' => (int) $USER->id,
            ]);
            return (int) $existing->id;
        }

        // A new link starts pending only when the site requires the learner's
        // consent; otherwise the guardian has access immediately.
        $consentstatus = self::consent_required() ? self::CONSENT_PENDING : self::CONSENT_GRANTED;

        return (int) $DB->insert_record(self::TABLE, (object) [
            'guardianid'    => $guardianid,
            'learnerid'     => $learnerid,
            'relationship'  => $relationship,
            'consentstatus' => $consentstatus,
            'timecreated'   => $now,
            'timemodified'  => $now,
            'usermodified'  => (int) $USER->id,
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

        $link = $DB->get_record(self::TABLE, ['id' => $id]);
        $deleted = $DB->delete_records(self::TABLE, ['id' => $id]);

        if ($link) {
            \local_educheckoutsms_core\event\guardian_link_deleted::create([
                'context'       => \context_system::instance(),
                'objectid'      => $id,
                'relateduserid' => (int) $link->learnerid,
                'other'         => ['guardianid' => (int) $link->guardianid],
            ])->trigger();
        }

        return $deleted;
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

        $link = $DB->get_record(self::TABLE, ['id' => $id, 'learnerid' => $learnerid]);
        if (!$link) {
            return false;
        }

        $DB->delete_records(self::TABLE, ['id' => $id, 'learnerid' => $learnerid]);

        \local_educheckoutsms_core\event\guardian_link_deleted::create([
            'context'       => \context_system::instance(),
            'objectid'      => $id,
            'relateduserid' => (int) $link->learnerid,
            'other'         => ['guardianid' => (int) $link->guardianid, 'scope' => 'learner'],
        ])->trigger();

        return true;
    }

    /**
     * Grants a pending guardian link on behalf of the learner it concerns.
     *
     * Scoped to the learner, so a learner can only approve a guardian asking to
     * follow them. Returns false when the link is not this learner's (or does
     * not exist). A link that is already granted stays granted.
     *
     * @param  int  $id        The link id.
     * @param  int  $learnerid The learner approving the link.
     * @return bool            True if the link belongs to this learner.
     */
    public static function grant_consent(int $id, int $learnerid): bool {
        global $DB, $USER;

        if (!$DB->record_exists(self::TABLE, ['id' => $id, 'learnerid' => $learnerid])) {
            return false;
        }

        $DB->update_record(self::TABLE, (object) [
            'id'            => $id,
            'consentstatus' => self::CONSENT_GRANTED,
            'timemodified'  => time(),
            'usermodified'  => (int) $USER->id,
        ]);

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
     * Returns the granted links for the learners a guardian follows.
     *
     * Only consent-granted links are returned, since these gate the guardian's
     * access: a pending link gives no access until the learner approves it.
     *
     * @param  int   $guardianid The guardian user id.
     * @return array             Granted link records keyed by id.
     */
    public static function get_wards(int $guardianid): array {
        global $DB;

        return $DB->get_records(
            self::TABLE,
            ['guardianid' => $guardianid, 'consentstatus' => self::CONSENT_GRANTED],
            'timecreated ASC'
        );
    }

    /**
     * Returns the learner user records a guardian follows, ordered by name.
     *
     * Only consent-granted wards are returned (this feeds the guardian portal
     * picker). Selects the full name fields so fullname() renders without the
     * missing phonetic/alternate-name notice (CLAUDE.md §5.1).
     *
     * @param  int   $guardianid The guardian user id.
     * @return array             Granted learner user records keyed by id.
     */
    public static function get_ward_users(int $guardianid): array {
        global $DB;

        $namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
        $sql = "SELECT u.id{$namefields}
                  FROM {local_educheckoutsms_core_guardians} g
                  JOIN {user} u ON u.id = g.learnerid
                 WHERE g.guardianid = :guardianid
                   AND g.consentstatus = :granted
              ORDER BY u.lastname, u.firstname";

        return $DB->get_records_sql($sql, [
            'guardianid' => $guardianid,
            'granted'    => self::CONSENT_GRANTED,
        ]);
    }

    /**
     * Returns the links for the guardians of a learner, granted and pending.
     *
     * Unlike the guardian-side lookups, this returns every link so the learner
     * can see and act on a pending request as well as their active guardians.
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
     * warning. Only consent-granted guardians are returned, so alerts and other
     * fan-outs never reach a guardian whose link is still pending.
     *
     * @param  int   $learnerid The learner user id.
     * @return array            Granted guardian user records keyed by id.
     */
    public static function get_guardian_users(int $learnerid): array {
        global $DB;

        $sql = "SELECT u.*
                  FROM {local_educheckoutsms_core_guardians} g
                  JOIN {user} u ON u.id = g.guardianid
                 WHERE g.learnerid = :learnerid
                   AND g.consentstatus = :granted
              ORDER BY u.lastname, u.firstname";

        return $DB->get_records_sql($sql, [
            'learnerid' => $learnerid,
            'granted'   => self::CONSENT_GRANTED,
        ]);
    }

    /**
     * Whether a guardian has a granted link to a learner.
     *
     * The access check for the guardian portal: a pending link does not count,
     * so a guardian cannot see a learner's data until consent is granted.
     *
     * @param  int  $guardianid The guardian user id.
     * @param  int  $learnerid  The learner user id.
     * @return bool             True when a granted link exists.
     */
    public static function is_guardian_of(int $guardianid, int $learnerid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, [
            'guardianid'    => $guardianid,
            'learnerid'     => $learnerid,
            'consentstatus' => self::CONSENT_GRANTED,
        ]);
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
