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
 * Inbound-document vault for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\welfare;

/**
 * Stores and answers a learner's inbound documents.
 *
 * A document is a file a learner supplies to the institution — a photo ID, a
 * prior transcript — as distinct from the certificates and transcripts the
 * platform itself generates. Each document is one metadata row plus one stored
 * file in the welfaredocument file area, keyed by the row id. Sensitive personal
 * data: gated by the vault kill-switch, and every download and management action
 * is capability-checked at the boundary (managewelfare).
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class document_manager {
    /** The document-metadata table. */
    const TABLE = 'local_educheckoutsms_core_documents';

    /** The file area the stored documents live in (itemid = document id). */
    const FILEAREA = 'welfaredocument';

    /**
     * The document categories offered on upload.
     *
     * Stored as the category key; each maps to a doctype_{key} lang string.
     *
     * @var string[]
     */
    const DOCTYPES = ['id', 'transcript', 'medical', 'other'];

    /** Maximum documents to purge per retention run, so a backlog cannot starve cron. */
    const RETENTION_BATCH = 200;

    /**
     * Whether the document vault is enabled.
     *
     * The kill-switch (CLAUDE.md §8): with it off, the vault pages are
     * unavailable and no document can be uploaded or downloaded. Unset counts
     * as off.
     *
     * @return bool True when the vault is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'document_vault_enabled') === '1';
    }

    /**
     * Options for the document filemanager and its file area.
     *
     * Shared by the upload form, the pluginfile callback, and the Privacy API so
     * the same limits and accepted types govern every touch point. One durable
     * internal file per document — no external repository aliases that could
     * later become unreachable for review or a Privacy export.
     *
     * @return array The filemanager options array.
     */
    public static function filemanager_options(): array {
        global $CFG;

        // FILE_INTERNAL is defined in repository/lib.php (not filelib), which is
        // not guaranteed loaded when a form builds its elements; require it so the
        // constant is always defined.
        require_once($CFG->dirroot . '/repository/lib.php');

        return [
            'subdirs'        => 0,
            'maxfiles'       => 1,
            'maxbytes'       => $CFG->maxbytes,
            'return_types'   => FILE_INTERNAL,
            'accepted_types' => ['.pdf', '.doc', '.docx', '.odt', '.rtf', '.txt', '.png', '.jpg', '.jpeg'],
        ];
    }

    /**
     * Stores an uploaded document for a learner.
     *
     * Inserts the metadata row, saves the draft file against it (itemid = the new
     * row id), then records the stored file's name. A document with no uploaded
     * file is meaningless, so if the draft area held nothing the row is rolled
     * back and 0 is returned.
     *
     * @param  int         $userid      The learner the document belongs to.
     * @param  string|null $doctype     The document category, or null.
     * @param  string|null $description An optional description, or null.
     * @param  int         $draftitemid The draft area holding the uploaded file.
     * @return int                      The document id, or 0 if nothing was stored.
     */
    public static function store(int $userid, ?string $doctype, ?string $description, int $draftitemid): int {
        global $DB, $USER, $CFG;

        if ($userid <= 0) {
            return 0;
        }

        require_once($CFG->libdir . '/filelib.php');

        $doctype = ($doctype !== null && in_array($doctype, self::DOCTYPES, true)) ? $doctype : null;
        $description = ($description !== null && trim($description) !== '') ? trim($description) : null;
        $now = time();

        $id = (int) $DB->insert_record(self::TABLE, (object) [
            'userid'       => $userid,
            'doctype'      => $doctype,
            'filename'     => '',
            'description'  => $description,
            'timecreated'  => $now,
            'usermodified' => (int) $USER->id,
        ]);

        file_save_draft_area_files(
            $draftitemid,
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            self::FILEAREA,
            $id,
            self::filemanager_options()
        );

        $file = self::get_file($id);
        if (!$file) {
            // No file was actually uploaded — drop the empty metadata row.
            // Security-lint: ignore S12 (rolls back the just-created empty row on a failed upload; not an auditable deletion).
            $DB->delete_records(self::TABLE, ['id' => $id]);
            return 0;
        }

        $DB->set_field(self::TABLE, 'filename', $file->get_filename(), ['id' => $id]);

        return $id;
    }

    /**
     * Returns a document metadata row, or null if it does not exist.
     *
     * @param  int            $id The document id.
     * @return \stdClass|null     The metadata record, or null.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns a learner's documents, newest first.
     *
     * @param  int   $userid The learner user id.
     * @return array         Document metadata records keyed by id.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC');
    }

    /**
     * Returns the stored file for a document, or null if none is stored.
     *
     * @param  int                     $id The document id.
     * @return \stored_file|null            The stored file, or null.
     */
    public static function get_file(int $id): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            self::FILEAREA,
            $id,
            'itemid, filepath, filename',
            false
        );

        $file = reset($files);

        return $file ?: null;
    }

    /**
     * Deletes a document — both its stored file and its metadata row.
     *
     * @param  int  $id The document id.
     * @return void
     */
    public static function delete(int $id): void {
        global $DB;

        $document = $DB->get_record(self::TABLE, ['id' => $id]);

        get_file_storage()->delete_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            self::FILEAREA,
            $id
        );

        $DB->delete_records(self::TABLE, ['id' => $id]);

        if ($document) {
            \local_educheckoutsms_core\event\document_deleted::create([
                'context'       => \context_system::instance(),
                'objectid'      => $id,
                'relateduserid' => (int) $document->userid,
            ])->trigger();
        }
    }

    /**
     * Deletes every document belonging to a learner.
     *
     * Used by the privacy erasure path. Removes each document's stored file
     * before its metadata row.
     *
     * @param  int  $userid The learner user id.
     * @return void
     */
    public static function delete_for_user(int $userid): void {
        global $DB;

        $documents = $DB->get_records(self::TABLE, ['userid' => $userid], '', 'id');
        foreach ($documents as $document) {
            // Security-lint: ignore P1 (per-document delete removes the stored file with its row; bounded per learner).
            self::delete((int) $document->id);
        }
    }

    /**
     * Returns the retention cut-off timestamp: documents uploaded before it
     * are past the retention period.
     *
     * Uses calendar arithmetic to step back whole months (CLAUDE.md §5.6) —
     * never a fixed DAYSECS jump, which would drift by an hour across a DST
     * changeover. The day is clamped to the target month's length so a 31st
     * never rolls into the following month.
     *
     * @param  int $now    The reference "now" timestamp.
     * @param  int $months How many whole months of retention to keep.
     * @return int         The cut-off timestamp.
     */
    public static function retention_cutoff(int $now, int $months): int {
        $parts = usergetdate($now);
        $year  = (int) $parts['year'];
        $month = (int) $parts['mon'] - $months;
        while ($month < 1) {
            $month += 12;
            $year--;
        }
        $day = min((int) $parts['mday'], (int) date('t', make_timestamp($year, $month, 1)));

        return make_timestamp(
            $year,
            $month,
            $day,
            (int) $parts['hours'],
            (int) $parts['minutes'],
            (int) $parts['seconds']
        );
    }

    /**
     * Purges documents whose retention period has lapsed.
     *
     * Selects only documents older than the cut-off in SQL, before applying the
     * per-run cap (CLAUDE.md §8.1), so the batch is always actionable work and a
     * backlog cannot stall on a non-eligible prefix. Oldest are purged first;
     * each document's stored file is removed with its row. Returns the number
     * purged this run.
     *
     * @param  int $months How many whole months of documents to keep.
     * @param  int $limit  The maximum number of documents to purge this run.
     * @return int         The number of documents purged.
     */
    public static function purge_expired(int $months, int $limit = self::RETENTION_BATCH): int {
        global $DB;

        if ($months <= 0) {
            return 0;
        }

        $cutoff = self::retention_cutoff(time(), $months);
        $documents = $DB->get_records_select(
            self::TABLE,
            'timecreated < :cutoff',
            ['cutoff' => $cutoff],
            'timecreated ASC',
            'id',
            0,
            $limit
        );

        foreach ($documents as $document) {
            // Security-lint: ignore P1 (per-document delete removes the stored file with its row; batch capped at the limit).
            self::delete((int) $document->id);
        }

        return count($documents);
    }
}
