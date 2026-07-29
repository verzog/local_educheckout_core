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
 * Unit tests for the EducheckoutSMS Platform document vault.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\welfare;

/**
 * Tests the inbound-document vault store and its file handling.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\welfare\document_manager
 */
final class document_manager_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Builds a draft file area holding one file and returns its itemid.
     *
     * @param  string $filename The file name.
     * @param  string $content  The file content.
     * @return int              The draft area itemid.
     */
    private function make_draft(string $filename, string $content): int {
        global $USER;

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea'  => 'draft',
            'itemid'    => $draftid,
            'filepath'  => '/',
            'filename'  => $filename,
        ], $content);

        return $draftid;
    }

    /**
     * The kill-switch is off by default and on only when set.
     *
     * @return void
     */
    public function test_is_enabled(): void {
        $this->assertFalse(document_manager::is_enabled());

        set_config('document_vault_enabled', 1, 'local_educheckoutsms_core');
        $this->assertTrue(document_manager::is_enabled());
    }

    /**
     * A store saves the metadata, records the file name, and keeps the file.
     *
     * @return void
     */
    public function test_store_creates_document_and_file(): void {
        $user = $this->getDataGenerator()->create_user();
        $draft = $this->make_draft('passport.pdf', 'PDF-CONTENT');

        $id = document_manager::store((int) $user->id, 'id', 'Passport scan', $draft);

        $this->assertGreaterThan(0, $id);

        $record = document_manager::get($id);
        $this->assertSame((int) $user->id, (int) $record->userid);
        $this->assertSame('id', $record->doctype);
        $this->assertSame('Passport scan', $record->description);
        $this->assertSame('passport.pdf', $record->filename);

        $file = document_manager::get_file($id);
        $this->assertNotNull($file);
        $this->assertSame('passport.pdf', $file->get_filename());
    }

    /**
     * An unknown category is stored as null rather than kept.
     *
     * @return void
     */
    public function test_store_rejects_unknown_type(): void {
        $user = $this->getDataGenerator()->create_user();
        $draft = $this->make_draft('note.txt', 'x');

        $id = document_manager::store((int) $user->id, 'bogus', null, $draft);

        $this->assertNull(document_manager::get($id)->doctype);
    }

    /**
     * A store with no uploaded file records nothing.
     *
     * @return void
     */
    public function test_store_empty_draft_returns_zero(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $emptydraft = file_get_unused_draft_itemid();

        $id = document_manager::store((int) $user->id, null, null, $emptydraft);

        $this->assertSame(0, $id);
        $this->assertSame(0, $DB->count_records(document_manager::TABLE, ['userid' => $user->id]));
    }

    /**
     * get_for_user returns only that learner's documents.
     *
     * @return void
     */
    public function test_get_for_user(): void {
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();

        document_manager::store((int) $user->id, 'id', null, $this->make_draft('a.pdf', 'a'));
        document_manager::store((int) $user->id, 'transcript', null, $this->make_draft('b.pdf', 'b'));
        document_manager::store((int) $other->id, 'id', null, $this->make_draft('c.pdf', 'c'));

        $this->assertCount(2, document_manager::get_for_user((int) $user->id));
        $this->assertCount(1, document_manager::get_for_user((int) $other->id));
    }

    /**
     * Deleting a document removes both its file and its metadata row.
     *
     * @return void
     */
    public function test_delete_removes_file_and_record(): void {
        $user = $this->getDataGenerator()->create_user();
        $id = document_manager::store((int) $user->id, 'id', null, $this->make_draft('a.pdf', 'a'));

        document_manager::delete($id);

        $this->assertNull(document_manager::get($id));
        $this->assertNull(document_manager::get_file($id));
    }

    /**
     * delete_for_user clears every document belonging to a learner.
     *
     * @return void
     */
    public function test_delete_for_user(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $first = document_manager::store((int) $user->id, 'id', null, $this->make_draft('a.pdf', 'a'));
        document_manager::store((int) $user->id, 'transcript', null, $this->make_draft('b.pdf', 'b'));

        document_manager::delete_for_user((int) $user->id);

        $this->assertSame(0, $DB->count_records(document_manager::TABLE, ['userid' => $user->id]));
        $this->assertNull(document_manager::get_file($first));
    }

    /**
     * The retention cut-off steps back whole calendar months, including across
     * a year boundary, rather than by a fixed day count.
     *
     * @return void
     */
    public function test_retention_cutoff(): void {
        // Twelve months before a mid-month date is the same day, one year back.
        $cutoff = document_manager::retention_cutoff(make_timestamp(2026, 7, 14, 10, 0, 0), 12);
        $parts = usergetdate($cutoff);
        $this->assertSame(2025, $parts['year']);
        $this->assertSame(7, $parts['mon']);
        $this->assertSame(14, $parts['mday']);

        // Two months before January lands in November of the previous year.
        $crossyear = document_manager::retention_cutoff(make_timestamp(2026, 1, 15, 0, 0, 0), 2);
        $parts = usergetdate($crossyear);
        $this->assertSame(2025, $parts['year']);
        $this->assertSame(11, $parts['mon']);
    }

    /**
     * The retention sweep deletes documents past the period and keeps the rest.
     *
     * @return void
     */
    public function test_purge_expired_removes_old_keeps_recent(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $old = document_manager::store((int) $user->id, 'id', null, $this->make_draft('old.pdf', 'old'));
        $recent = document_manager::store((int) $user->id, 'id', null, $this->make_draft('recent.pdf', 'new'));

        // Backdate the first document well beyond a 12-month retention window.
        $DB->set_field(document_manager::TABLE, 'timecreated', make_timestamp(2020, 1, 1, 0, 0, 0), ['id' => $old]);

        $purged = document_manager::purge_expired(12);

        $this->assertSame(1, $purged);
        $this->assertNull(document_manager::get($old));
        $this->assertNull(document_manager::get_file($old));
        $this->assertNotNull(document_manager::get($recent));
        $this->assertNotNull(document_manager::get_file($recent));
    }

    /**
     * The retention sweep processes at most the batch cap per run.
     *
     * @return void
     */
    public function test_purge_expired_respects_cap(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $ids = [];
        foreach (['a', 'b', 'c'] as $name) {
            $id = document_manager::store((int) $user->id, 'id', null, $this->make_draft($name . '.pdf', $name));
            $DB->set_field(document_manager::TABLE, 'timecreated', make_timestamp(2020, 1, 1, 0, 0, 0), ['id' => $id]);
            $ids[] = $id;
        }

        $purged = document_manager::purge_expired(12, 2);

        $this->assertSame(2, $purged);
        $this->assertSame(1, $DB->count_records(document_manager::TABLE, ['userid' => $user->id]));
    }

    /**
     * A zero-month retention period purges nothing, even for old documents.
     *
     * @return void
     */
    public function test_purge_expired_noop_when_zero_months(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $id = document_manager::store((int) $user->id, 'id', null, $this->make_draft('old.pdf', 'old'));
        $DB->set_field(document_manager::TABLE, 'timecreated', make_timestamp(2020, 1, 1, 0, 0, 0), ['id' => $id]);

        $this->assertSame(0, document_manager::purge_expired(0));
        $this->assertNotNull(document_manager::get($id));
    }
}
