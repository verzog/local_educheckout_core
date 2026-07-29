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
 * Unit tests for the EducheckoutSMS Platform invoice manager.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\invoice;

use local_educheckoutsms_core\payment\manager as payment_manager;

/**
 * Tests for invoice generation, numbering, snapshotting, and storage.
 *
 * generate_for_payment() renders through the invoice engine end to end, so
 * these tests also confirm a real PDF is produced and stored.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\invoice\manager
 * @covers     \local_educheckoutsms_core\invoice\engine
 */
final class manager_test extends \advanced_testcase {
    /**
     * Resets the database and pins the GST rate before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('gst_rate', '10', 'local_educheckoutsms_core');
        // Generation requires a seller identity, so configure a minimal one.
        set_config('invoice_business_name', 'Test Co', 'local_educheckoutsms_core');
        set_config('invoice_business_abn', '11 111 111 111', 'local_educheckoutsms_core');
    }

    /**
     * Records a settled payment ready to be invoiced.
     *
     * @param  float       $amount  Gross, GST-inclusive amount.
     * @param  string|null $pathway The pathway, or null for core.
     * @param  string      $purpose The payment purpose.
     * @param  int|null    $userid  The buyer, or null to create one.
     * @return \stdClass             The paid payment record.
     */
    private function paid_payment(
        float $amount = 110.00,
        ?string $pathway = null,
        string $purpose = payment_manager::PURPOSE_COURSE,
        ?int $userid = null
    ): \stdClass {
        $userid = $userid ?? $this->getDataGenerator()->create_user()->id;

        return payment_manager::record(
            $userid,
            $amount,
            $pathway,
            null,
            payment_manager::STATUS_PAID,
            $purpose
        );
    }

    /**
     * generate_for_payment() writes an invoice row and stores a rendered PDF.
     *
     * @return void
     */
    public function test_generate_creates_record_and_pdf(): void {
        global $DB;

        $payment = $this->paid_payment();

        $invoice = manager::generate_for_payment($payment->id);

        $this->assertNotNull($invoice);
        $this->assertGreaterThan(0, $invoice->id);
        $this->assertSame(1, (int) $invoice->sequence);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-000001$/', $invoice->invoicenumber);
        $this->assertTrue($DB->record_exists(manager::TABLE, ['id' => $invoice->id]));

        $file = manager::get_file($invoice->id);
        $this->assertNotNull($file);
        $this->assertGreaterThan(0, $file->get_filesize());
        // The engine must produce a real PDF document.
        $this->assertStringStartsWith('%PDF', $file->get_content());
    }

    /**
     * Only a settled payment is invoiced; a pending one yields nothing.
     *
     * @return void
     */
    public function test_pending_payment_not_invoiced(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $payment = payment_manager::record($user->id, 110.00);

        $this->assertNull(manager::generate_for_payment($payment->id));
        $this->assertFalse($DB->record_exists(manager::TABLE, ['paymentid' => $payment->id]));
    }

    /**
     * A refunded payment is not invoiced either.
     *
     * @return void
     */
    public function test_refunded_payment_not_invoiced(): void {
        $user = $this->getDataGenerator()->create_user();
        $payment = payment_manager::record($user->id, 110.00);
        payment_manager::mark_paid($payment->id);
        payment_manager::mark_refunded($payment->id);

        $this->assertNull(manager::generate_for_payment($payment->id));
    }

    /**
     * Generation is idempotent: a repeat returns the same invoice, not a second.
     *
     * @return void
     */
    public function test_generation_is_idempotent(): void {
        global $DB;

        $payment = $this->paid_payment();

        $first = manager::generate_for_payment($payment->id);
        $second = manager::generate_for_payment($payment->id);

        // A fresh insert returns an int id, a re-fetch a string on some drivers,
        // so compare loosely: the point is that it is the same invoice.
        $this->assertEquals($first->id, $second->id);
        $this->assertSame(1, $DB->count_records(manager::TABLE, ['paymentid' => $payment->id]));
    }

    /**
     * Invoice numbers are allocated sequentially across payments.
     *
     * @return void
     */
    public function test_sequential_numbering(): void {
        $firstpayment = $this->paid_payment();
        $secondpayment = $this->paid_payment();

        $first = manager::generate_for_payment($firstpayment->id);
        $second = manager::generate_for_payment($secondpayment->id);

        $this->assertSame(1, (int) $first->sequence);
        $this->assertSame(2, (int) $second->sequence);
        $this->assertNotEquals($first->invoicenumber, $second->invoicenumber);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-000002$/', $second->invoicenumber);
    }

    /**
     * The configured prefix is used in the invoice number.
     *
     * @return void
     */
    public function test_configured_prefix_used(): void {
        set_config('invoice_number_prefix', 'TAX', 'local_educheckoutsms_core');
        $payment = $this->paid_payment();

        $invoice = manager::generate_for_payment($payment->id);

        $this->assertStringStartsWith('TAX-', $invoice->invoicenumber);
    }

    /**
     * The amount and GST are snapshotted from the settled payment.
     *
     * @return void
     */
    public function test_amount_and_gst_snapshotted(): void {
        $payment = $this->paid_payment(110.00);

        $invoice = manager::generate_for_payment($payment->id);

        $this->assertEquals(110.00, (float) $invoice->amount);
        $this->assertEquals(10.00, (float) $invoice->gst);
        $this->assertSame($payment->currency, $invoice->currency);
    }

    /**
     * Buyer and seller identity are snapshotted at generation time.
     *
     * @return void
     */
    public function test_buyer_and_seller_snapshotted(): void {
        set_config('invoice_business_name', 'Acme Training Pty Ltd', 'local_educheckoutsms_core');
        set_config('invoice_business_abn', '12 345 678 901', 'local_educheckoutsms_core');
        set_config('invoice_business_address', "1 Example St\nSydney NSW 2000", 'local_educheckoutsms_core');

        $user = $this->getDataGenerator()->create_user([
            'firstname' => 'Jamie',
            'lastname'  => 'Buyer',
            'email'     => 'jamie.buyer@example.com',
        ]);
        $payment = $this->paid_payment(110.00, null, payment_manager::PURPOSE_COURSE, $user->id);

        $invoice = manager::generate_for_payment($payment->id);

        $this->assertSame(fullname($user), $invoice->buyername);
        $this->assertSame('jamie.buyer@example.com', $invoice->buyeremail);
        $this->assertSame('Acme Training Pty Ltd', $invoice->sellername);
        $this->assertSame('12 345 678 901', $invoice->sellerabn);
        $this->assertStringContainsString('Sydney NSW 2000', $invoice->selleraddress);
    }

    /**
     * Later edits to the business settings never change an issued invoice.
     *
     * @return void
     */
    public function test_settings_edit_does_not_change_issued_invoice(): void {
        set_config('invoice_business_name', 'Original Name', 'local_educheckoutsms_core');
        $payment = $this->paid_payment();

        $invoice = manager::generate_for_payment($payment->id);
        $before = manager::get_file($invoice->id)->get_content();

        // Change the business identity after the invoice was issued.
        set_config('invoice_business_name', 'Renamed Business', 'local_educheckoutsms_core');

        $stored = manager::get($invoice->id);
        $this->assertSame('Original Name', $stored->sellername);
        $after = manager::get_file($invoice->id)->get_content();
        $this->assertSame($before, $after);
    }

    /**
     * The line-item description reflects the payment purpose and pathway.
     *
     * @return void
     */
    public function test_description_reflects_purpose_and_pathway(): void {
        $payment = $this->paid_payment(50.00, 'vet', payment_manager::PURPOSE_LICENCE);

        $invoice = manager::generate_for_payment($payment->id);

        $this->assertStringContainsString(get_string('invoice_line_licence', 'local_educheckoutsms_core'), $invoice->description);
        $this->assertStringContainsString(get_string('pathway_vet', 'local_educheckoutsms_core'), $invoice->description);
    }

    /**
     * The finders resolve an invoice by id, payment, number, and user.
     *
     * @return void
     */
    public function test_finders(): void {
        $payment = $this->paid_payment();
        $invoice = manager::generate_for_payment($payment->id);

        // Re-fetched ids are strings on some DB drivers, so compare loosely.
        $this->assertEquals($invoice->id, manager::get($invoice->id)->id);
        $this->assertEquals($invoice->id, manager::get_by_payment($payment->id)->id);
        $this->assertEquals($invoice->id, manager::get_by_number($invoice->invoicenumber)->id);

        $foruser = manager::get_for_user((int) $payment->userid);
        $this->assertArrayHasKey($invoice->id, $foruser);
    }

    /**
     * get_file() returns null for an invoice id that does not exist.
     *
     * @return void
     */
    public function test_get_file_unknown_returns_null(): void {
        $this->assertNull(manager::get_file(999999));
    }

    /**
     * The kill-switch reflects the invoicing_enabled setting.
     *
     * @return void
     */
    public function test_is_enabled_reflects_setting(): void {
        $this->assertFalse(manager::is_enabled());
        set_config('invoicing_enabled', '1', 'local_educheckoutsms_core');
        $this->assertTrue(manager::is_enabled());
    }

    /**
     * is_configured() requires both the business name and ABN.
     *
     * @return void
     */
    public function test_is_configured_requires_name_and_abn(): void {
        $this->assertTrue(manager::is_configured());

        unset_config('invoice_business_abn', 'local_educheckoutsms_core');
        $this->assertFalse(manager::is_configured());
    }

    /**
     * With no seller identity, generation is refused and writes no invoice.
     *
     * @return void
     */
    public function test_refuses_when_seller_unconfigured(): void {
        global $DB;

        unset_config('invoice_business_name', 'local_educheckoutsms_core');
        unset_config('invoice_business_abn', 'local_educheckoutsms_core');
        $payment = $this->paid_payment();

        $this->assertNull(manager::generate_for_payment($payment->id));
        $this->assertFalse($DB->record_exists(manager::TABLE, ['paymentid' => $payment->id]));
    }

    /**
     * Erasing an invoice row never lets a later invoice reuse its number.
     *
     * The counter is persisted in config, not derived from the surviving rows,
     * so a privacy erasure of the highest invoice cannot move numbering back.
     *
     * @return void
     */
    public function test_numbering_survives_row_deletion(): void {
        global $DB;

        manager::generate_for_payment($this->paid_payment()->id);
        $second = manager::generate_for_payment($this->paid_payment()->id);
        $this->assertSame(2, (int) $second->sequence);

        // Erase the highest invoice row, as a privacy erasure would.
        $DB->delete_records(manager::TABLE, ['id' => $second->id]);

        $third = manager::generate_for_payment($this->paid_payment()->id);
        $this->assertSame(3, (int) $third->sequence);
        $this->assertNotEquals($second->invoicenumber, $third->invoicenumber);
    }

    /**
     * Generating an invoice emails it only when the on-issue toggle is set.
     *
     * @return void
     */
    public function test_generate_auto_emails_only_when_enabled(): void {
        // Toggle off (default): generating sends nothing.
        $sink = $this->redirectEmails();
        manager::generate_for_payment($this->paid_payment()->id);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();

        // Toggle on: generating emails the invoice to the buyer.
        set_config('email_invoice_on_issue', '1', 'local_educheckoutsms_core');
        $sink = $this->redirectEmails();
        manager::generate_for_payment($this->paid_payment()->id);
        $this->assertCount(1, $sink->get_messages());
    }
}
