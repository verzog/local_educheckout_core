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
 * Tax-invoice generation and storage for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\invoice;

use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Generates tax invoices from settled payments and serves the stored documents.
 *
 * generate_for_payment() writes a row to local_educheckoutsms_core_invoices,
 * renders the invoice PDF, and stores it immutably in a file area keyed by the
 * invoice id — so, like an issued certificate, the document never changes even
 * if the business identity settings or the buyer's name are edited later. The
 * buyer/seller identity and the amounts are all snapshotted at generation time.
 *
 * Invoices are numbered sequentially. Allocation of the next number happens
 * under a named lock so two settlements arriving at once cannot claim the same
 * number, and a unique index on paymentid makes generation idempotent: a
 * repeated settlement webhook returns the existing invoice rather than a second.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class manager {
    /** The invoice table. */
    const TABLE = 'local_educheckoutsms_core_invoices';

    /** File area the rendered invoice PDFs are stored in. */
    const FILEAREA = 'invoice';

    /** Lock factory type used to serialise invoice-number allocation. */
    const LOCK_TYPE = 'local_educheckoutsms_core_invoice';

    /** Lock resource name for invoice-number allocation. */
    const LOCK_RESOURCE = 'invoice_number';

    /** Seconds to wait for the numbering lock before giving up. */
    const LOCK_TIMEOUT = 10;

    /** Invoice-number prefix used when the setting is blank. */
    const DEFAULT_PREFIX = 'INV';

    /** Config key holding the monotonic invoice-number counter. */
    const COUNTER_KEY = 'invoice_last_sequence';

    /** Maximum prefix length, so the formatted number always fits the column. */
    const MAX_PREFIX = 16;

    /**
     * Whether invoice generation is enabled.
     *
     * This is the kill-switch (CLAUDE.md §8): with it unticked, no invoice is
     * generated automatically on settlement nor manually from the report, so a
     * misconfigured business identity can be corrected before any invoice is
     * issued — without a code change.
     *
     * @return bool True when invoicing is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckoutsms_core', 'invoicing_enabled') === '1';
    }

    /**
     * Whether the seller identity required for a valid tax invoice is set.
     *
     * An Australian tax invoice must carry the seller's identity and ABN, so
     * invoices are not generated until both are configured — an enabled toggle
     * with blank identity would otherwise freeze that identity into immutable
     * documents that omit what the format promises.
     *
     * @return bool True when the business name and ABN are both set.
     */
    public static function is_configured(): bool {
        $name = trim((string) get_config('local_educheckoutsms_core', 'invoice_business_name'));
        $abn = trim((string) get_config('local_educheckoutsms_core', 'invoice_business_abn'));

        return $name !== '' && $abn !== '';
    }

    /**
     * Generates the tax invoice for a settled payment, or returns the existing one.
     *
     * Only a payment in the paid state is invoiced. Generation is idempotent:
     * one invoice per payment, so a repeated call (e.g. a redelivered settlement
     * webhook) returns the invoice already issued. Never throws — a failure
     * returns null and is logged, so it can never turn a recorded settlement
     * into a Stripe retry.
     *
     * @param  int             $paymentid The settled payment to invoice.
     * @return \stdClass|null              The invoice record, or null if not generated.
     */
    public static function generate_for_payment(int $paymentid): ?\stdClass {
        $payment = payment_manager::get($paymentid);
        if (!$payment || $payment->status !== payment_manager::STATUS_PAID) {
            // Only a settled payment is a taxable supply to invoice.
            return null;
        }

        // Cheap pre-check before taking the lock: most calls find nothing to do.
        $existing = self::get_by_payment($paymentid);
        if ($existing) {
            return $existing;
        }

        if (!self::is_configured()) {
            // No seller identity yet: refuse rather than freeze a blank seller
            // into an immutable tax invoice. A normal config state, not an error.
            return null;
        }

        $lock = self::acquire_number_lock();
        if (!$lock) {
            // Could not serialise number allocation; leave it ungenerated rather
            // than risk a duplicate number. The report page can generate it later.
            debugging(
                'local_educheckoutsms_core: could not acquire invoice numbering lock for payment ' . $paymentid,
                DEBUG_DEVELOPER
            );
            return null;
        }

        $record = null;
        try {
            // Re-check under the lock: a concurrent settlement may have created
            // the invoice between the pre-check and acquiring the lock.
            $existing = self::get_by_payment($paymentid);
            if ($existing) {
                return $existing;
            }

            $record = self::build_record($payment);
            self::persist($record);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: invoice generation failed for payment ' . $paymentid
                    . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
            return null;
        } finally {
            $lock->release();
        }

        // Email the buyer after releasing the lock, so a slow send never
        // serialises other invoice generation. Only a freshly created invoice
        // reaches here; the idempotent return-existing paths never re-send.
        self::maybe_email((int) $record->id);

        return $record;
    }

    /**
     * Emails a freshly generated invoice to the buyer when the toggle is on.
     *
     * Opt-in via email_invoice_on_issue and subject to the email kill-switch in
     * the messenger. Swallowed: a mail failure must never undo a stored invoice.
     *
     * @param  int  $invoiceid The invoice record id.
     * @return void
     */
    private static function maybe_email(int $invoiceid): void {
        if ((string) get_config('local_educheckoutsms_core', 'email_invoice_on_issue') !== '1') {
            return;
        }

        try {
            \local_educheckoutsms_core\messenger::email_invoice($invoiceid);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: invoice email failed for invoice ' . $invoiceid,
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Inserts, renders, and stores an invoice as one atomic unit.
     *
     * If rendering or file storage throws, the transaction is rolled back so no
     * invoice number is consumed and no row exists without its document; the
     * exception is re-raised for the caller to swallow. On success the record's
     * id is populated in place.
     *
     * @param  \stdClass $record The invoice record to persist (id set on return).
     * @return void
     */
    private static function persist(\stdClass $record): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $record->id = $DB->insert_record(self::TABLE, $record);
            $content = engine::render($record);
            self::store_file($record, $content);
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();
    }

    /**
     * Returns an invoice record by id, or null if it does not exist.
     *
     * @param  int             $invoiceid The invoice record id.
     * @return \stdClass|null              The record, or null.
     */
    public static function get(int $invoiceid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $invoiceid], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns the invoice generated for a payment, or null if none exists.
     *
     * @param  int             $paymentid The payment record id.
     * @return \stdClass|null              The invoice record, or null.
     */
    public static function get_by_payment(int $paymentid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['paymentid' => $paymentid], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns an invoice by its human-readable number, or null if none matches.
     *
     * @param  string          $number The invoice number (e.g. INV-2026-000042).
     * @return \stdClass|null           The invoice record, or null.
     */
    public static function get_by_number(string $number): ?\stdClass {
        global $DB;

        if ($number === '') {
            return null;
        }

        $record = $DB->get_record(self::TABLE, ['invoicenumber' => $number], '*', IGNORE_MISSING);

        return $record ?: null;
    }

    /**
     * Returns a user's invoices, most recent first.
     *
     * @param  int   $userid The Moodle user id.
     * @return array          Invoice records keyed by id, newest first.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC');
    }

    /**
     * Returns the most recent invoices across all users, newest first.
     *
     * @param  int   $limit The maximum number of invoices to return.
     * @return array         Invoice records keyed by id, newest first.
     */
    public static function get_recent(int $limit = 100): array {
        global $DB;

        return $DB->get_records(self::TABLE, null, 'timecreated DESC', '*', 0, $limit);
    }

    /**
     * Returns the stored invoice document for an invoice id.
     *
     * @param  int               $invoiceid The invoice record id.
     * @return \stored_file|null             The stored PDF, or null if absent.
     */
    public static function get_file(int $invoiceid): ?\stored_file {
        $record = self::get($invoiceid);
        if (!$record) {
            return null;
        }

        $file = get_file_storage()->get_file(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            self::FILEAREA,
            $invoiceid,
            '/',
            self::filename($record->invoicenumber)
        );

        return $file ?: null;
    }

    /**
     * Returns the stored filename for an invoice number.
     *
     * @param  string $number The invoice number.
     * @return string          The PDF filename.
     */
    public static function filename(string $number): string {
        return $number . '.pdf';
    }

    /**
     * Builds the invoice record for a settled payment, snapshotting all detail.
     *
     * Called only while the numbering lock is held, so the sequence it allocates
     * cannot collide with a concurrent generation.
     *
     * @param  \stdClass $payment The settled payment record.
     * @return \stdClass           The invoice record ready to insert.
     */
    private static function build_record(\stdClass $payment): \stdClass {
        [$sequence, $number] = self::allocate_next();
        [$buyername, $buyeremail] = self::buyer_details((int) $payment->userid);
        $seller = self::seller_details();

        return (object) [
            'paymentid'     => (int) $payment->id,
            'userid'        => (int) $payment->userid,
            'sequence'      => $sequence,
            'invoicenumber' => $number,
            'buyername'     => $buyername,
            'buyeremail'    => $buyeremail,
            'sellername'    => $seller->name,
            'sellerabn'     => $seller->abn,
            'selleraddress' => $seller->address,
            'description'   => self::describe_payment($payment),
            'amount'        => round((float) $payment->amount, 2),
            'gst'           => round((float) $payment->gst, 2),
            'currency'      => (string) $payment->currency,
            'pathway'       => $payment->pathway,
            'timecreated'   => time(),
        ];
    }

    /**
     * Allocates the next sequence value and formats it into an invoice number.
     *
     * The counter is persisted in config, not derived from MAX(sequence) alone,
     * so it stays monotonic even after a privacy erasure deletes the highest
     * invoice rows — a number is never reused. The row maximum is still consulted
     * as a floor, so a counter seeded behind existing rows (e.g. a dev install)
     * cannot collide. The year in the formatted number is the issue year (a
     * human-friendly tag), so numbering does not reset. Must be called under the
     * numbering lock.
     *
     * @return array A [sequence, number] pair.
     */
    private static function allocate_next(): array {
        global $DB;

        $counter = (int) get_config('local_educheckoutsms_core', self::COUNTER_KEY);
        $maxrow = (int) $DB->get_field_sql('SELECT MAX(sequence) FROM {' . self::TABLE . '}');
        $sequence = max($counter, $maxrow) + 1;

        // Persist the advanced counter before the row is written, so a failed
        // render leaves a gap rather than reusing the number next time.
        set_config(self::COUNTER_KEY, $sequence, 'local_educheckoutsms_core');

        return [$sequence, self::format_number($sequence)];
    }

    /**
     * Formats a sequence value into a human-readable invoice number.
     *
     * @param  int    $sequence The monotonic sequence value.
     * @return string            The formatted invoice number.
     */
    private static function format_number(int $sequence): string {
        $prefix = trim((string) get_config('local_educheckoutsms_core', 'invoice_number_prefix'));
        if ($prefix === '') {
            $prefix = self::DEFAULT_PREFIX;
        }
        // Cap the prefix so the formatted number always fits the 64-char column,
        // even if the setting was written past its validated length.
        $prefix = \core_text::substr($prefix, 0, self::MAX_PREFIX);

        return sprintf('%s-%s-%06d', $prefix, date('Y'), $sequence);
    }

    /**
     * Resolves the buyer's name and email as they stand at generation time.
     *
     * @param  int      $userid The buyer's Moodle user id.
     * @return string[]          A [name, email] pair; empty strings if unknown.
     */
    private static function buyer_details(int $userid): array {
        $user = \core_user::get_user($userid);
        if (!$user) {
            return ['', ''];
        }

        return [fullname($user), (string) $user->email];
    }

    /**
     * Reads the configured seller (business) identity for the invoice header.
     *
     * @return \stdClass An object with name, abn, and address strings.
     */
    private static function seller_details(): \stdClass {
        return (object) [
            'name'    => (string) get_config('local_educheckoutsms_core', 'invoice_business_name'),
            'abn'     => (string) get_config('local_educheckoutsms_core', 'invoice_business_abn'),
            'address' => (string) get_config('local_educheckoutsms_core', 'invoice_business_address'),
        ];
    }

    /**
     * Builds the line-item description from the payment's purpose and pathway.
     *
     * @param  \stdClass $payment The settled payment record.
     * @return string             The description text.
     */
    private static function describe_payment(\stdClass $payment): string {
        $component = 'local_educheckoutsms_core';

        $purposekey = 'invoice_line_' . $payment->purpose;
        $description = get_string_manager()->string_exists($purposekey, $component)
            ? get_string($purposekey, $component)
            : get_string('invoice_line_default', $component);

        if (!empty($payment->pathway)) {
            $pathwaykey = 'pathway_' . $payment->pathway;
            $pathwaylabel = get_string_manager()->string_exists($pathwaykey, $component)
                ? get_string($pathwaykey, $component)
                : $payment->pathway;
            $description .= ' (' . $pathwaylabel . ')';
        }

        return $description;
    }

    /**
     * Acquires the invoice-number allocation lock.
     *
     * @return \core\lock\lock|bool The held lock, or false if it could not be taken.
     */
    private static function acquire_number_lock() {
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);

        return $factory->get_lock(self::LOCK_RESOURCE, self::LOCK_TIMEOUT);
    }

    /**
     * Stores the rendered invoice document in the invoice file area.
     *
     * @param  \stdClass $record  The invoice record (with id and number).
     * @param  string    $content The rendered PDF bytes.
     * @return void
     */
    private static function store_file(\stdClass $record, string $content): void {
        $filerecord = [
            'contextid' => \context_system::instance()->id,
            'component' => 'local_educheckoutsms_core',
            'filearea'  => self::FILEAREA,
            'itemid'    => $record->id,
            'filepath'  => '/',
            'filename'  => self::filename($record->invoicenumber),
        ];

        get_file_storage()->create_file_from_string($filerecord, $content);
    }
}
