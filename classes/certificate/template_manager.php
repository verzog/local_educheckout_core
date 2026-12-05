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
 * Storage and resolution for certificate/transcript layout templates.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Reads, resolves, saves, and deletes admin-authored layout templates.
 *
 * resolve() picks the template to render for a given pathway: a pathway-specific
 * template wins, then the site-wide default, then null — at which point the
 * engine falls back to its hard-coded layout so a template-free install renders
 * exactly as before.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class template_manager {
    /** Database table holding the templates. */
    const TABLE = 'local_educheckoutsms_core_certtemplates';

    /** File area for images embedded in a template body. */
    const FILEAREA = 'template';

    /** Template type: a single-course certificate. */
    const TYPE_CERTIFICATE = 'certificate';

    /** Template type: an aggregated academic transcript. */
    const TYPE_TRANSCRIPT = 'transcript';

    /**
     * Returns a single template by id.
     *
     * @param  int             $id The template id.
     * @return \stdClass|null       The template record, or null if absent.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Resolves the template to render for a pathway and document type.
     *
     * @param  string|null     $pathway The issuing pathway, or null for none.
     * @param  string          $type    The document type (default certificate).
     * @return \stdClass|null            The template to use, or null for fallback.
     */
    public static function resolve(?string $pathway, string $type = self::TYPE_CERTIFICATE): ?\stdClass {
        // A template scoped to this exact pathway takes precedence.
        if (!empty($pathway)) {
            $scoped = self::first(['type' => $type, 'pathway' => $pathway, 'enabled' => 1]);
            if ($scoped) {
                return $scoped;
            }
        }

        // Otherwise the site-wide default for this type, if one is set. The
        // default must be site-wide (no pathway), so a pathway-scoped template
        // flagged default can never leak in as the fallback for other pathways.
        return self::first(['type' => $type, 'isdefault' => 1, 'enabled' => 1, 'pathway' => null]);
    }

    /**
     * Whether a resolved template will actually be rendered.
     *
     * A template with no body is ignored by the engine in favour of the
     * hard-coded fallback. Both the engine and the issuing manager consult this
     * so a certificate's stored templateid stays true to what rendered it.
     *
     * @param  \stdClass|null $template The resolved template, or null.
     * @return bool                      True when the template has a body to render.
     */
    public static function is_renderable(?\stdClass $template): bool {
        return $template !== null && trim((string) ($template->bodyhtml ?? '')) !== '';
    }

    /**
     * Returns every template of a type, newest first, for the management UI.
     *
     * @param  string      $type The document type to list.
     * @return \stdClass[]        Template records keyed by id.
     */
    public static function get_all(string $type = self::TYPE_CERTIFICATE): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['type' => $type], 'timemodified DESC, id DESC');
    }

    /**
     * Inserts or updates a template, keeping one default per type.
     *
     * @param  \stdClass $data The template fields (id present means update).
     * @return int             The saved template id.
     */
    public static function save(\stdClass $data): int {
        global $DB, $USER;

        $now = time();
        $record = clone $data;
        $record->type = $record->type ?? self::TYPE_CERTIFICATE;
        $record->timemodified = $now;
        $record->usermodified = $USER->id ?? 0;

        // The default flag is meaningful only for site-wide templates; a
        // pathway-scoped template can never be the default, so resolution and
        // the single-default rule below only ever deal with site-wide ones.
        if (!empty($record->pathway)) {
            $record->isdefault = 0;
        }

        $transaction = $DB->start_delegated_transaction();

        if (empty($record->id)) {
            $record->timecreated = $now;
            $record->id = $DB->insert_record(self::TABLE, $record);
        } else {
            $DB->update_record(self::TABLE, $record);
        }

        // Only one template may be the default for its type; clear the flag on
        // any sibling so resolution never has to choose between two defaults.
        if (!empty($record->isdefault)) {
            $DB->execute(
                'UPDATE {' . self::TABLE . '} SET isdefault = 0 WHERE type = ? AND id <> ?',
                [$record->type, $record->id]
            );
        }

        $transaction->allow_commit();

        return (int) $record->id;
    }

    /**
     * Deletes a template and any images embedded in its body.
     *
     * @param  int  $id The template id.
     * @return void
     */
    public static function delete(int $id): void {
        global $DB;

        if (!$DB->record_exists(self::TABLE, ['id' => $id])) {
            return;
        }

        get_file_storage()->delete_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            self::FILEAREA,
            $id
        );

        $DB->delete_records(self::TABLE, ['id' => $id]);

        \local_educheckoutsms_core\event\certificate_template_deleted::create([
            'context'  => \context_system::instance(),
            'objectid' => $id,
        ])->trigger();
    }

    /**
     * Returns the newest matching enabled template, or null.
     *
     * @param  array           $conditions Equality conditions for the lookup.
     * @return \stdClass|null               The matched record, or null.
     */
    private static function first(array $conditions): ?\stdClass {
        global $DB;

        $records = $DB->get_records(self::TABLE, $conditions, 'timemodified DESC, id DESC', '*', 0, 1);

        return $records ? reset($records) : null;
    }
}
