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
 * Unit tests for the EducheckoutSMS Platform messenger.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Tests for platform notification dispatch and the kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\messenger
 */
final class messenger_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A single-user notification is dispatched with the right envelope.
     *
     * @return void
     */
    public function test_notify_user_sends_when_enabled(): void {
        $sink = $this->redirectMessages();
        // The tier_overage provider is admin-scoped, so the recipient must hold
        // moodle/site:config or Moodle filters the notification out before it
        // reaches the sink; the site administrator does.
        $user = get_admin();

        $sent = messenger::notify_user($user, 'tier_overage', 'A subject', 'A body');

        $this->assertTrue($sent);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('local_educheckoutsms_core', $messages[0]->component);
        $this->assertSame('tier_overage', $messages[0]->eventtype);
        $this->assertSame((int) $user->id, (int) $messages[0]->useridto);
        $this->assertSame('A subject', $messages[0]->subject);
    }

    /**
     * The kill-switch suppresses a single-user notification entirely.
     *
     * @return void
     */
    public function test_notify_user_suppressed_by_killswitch(): void {
        set_config('email_enabled', '0', 'local_educheckoutsms_core');
        $sink = $this->redirectMessages();
        $user = $this->getDataGenerator()->create_user();

        $sent = messenger::notify_user($user, 'tier_overage', 'A subject', 'A body');

        $this->assertFalse($sent);
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * An admin broadcast reaches every administrator and reports the count.
     *
     * @return void
     */
    public function test_notify_admins_reaches_all_admins(): void {
        $sink = $this->redirectMessages();

        $sent = messenger::notify_admins('tier_overage', 'Overage', 'Body');

        $messages = $sink->get_messages();
        $this->assertGreaterThanOrEqual(1, $sent);
        $this->assertCount($sent, $messages);

        $adminids = array_map(static fn($a) => (int) $a->id, get_admins());
        $this->assertContains((int) $messages[0]->useridto, $adminids);
    }

    /**
     * The kill-switch suppresses an admin broadcast and reports zero.
     *
     * @return void
     */
    public function test_notify_admins_suppressed_by_killswitch(): void {
        set_config('email_enabled', '0', 'local_educheckoutsms_core');
        $sink = $this->redirectMessages();

        $sent = messenger::notify_admins('tier_overage', 'Overage', 'Body');

        $this->assertSame(0, $sent);
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * is_enabled reflects the setting, treating an unset value as enabled.
     *
     * @return void
     */
    public function test_is_enabled_defaults_on(): void {
        $this->assertTrue(messenger::is_enabled());

        set_config('email_enabled', '0', 'local_educheckoutsms_core');
        $this->assertFalse(messenger::is_enabled());

        set_config('email_enabled', '1', 'local_educheckoutsms_core');
        $this->assertTrue(messenger::is_enabled());
    }

    /**
     * A configured sender name does not stop delivery.
     *
     * @return void
     */
    public function test_configured_fromname_still_delivers(): void {
        set_config('email_fromname', 'EducheckoutSMS Billing', 'local_educheckoutsms_core');
        $sink = $this->redirectMessages();
        // The admin holds the capability the tier_overage provider requires.
        $user = get_admin();

        $this->assertTrue(messenger::notify_user($user, 'tier_overage', 'Subject', 'Body'));
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * A certificate is emailed to its recipient.
     *
     * @return void
     */
    public function test_email_certificate_sends_to_recipient(): void {
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user();
        $cert = \local_educheckoutsms_core\certificate\manager::issue($user->id);

        $sent = messenger::email_certificate($cert->id);

        $this->assertTrue($sent);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame($user->email, $messages[0]->to);
        $this->assertStringContainsString('Your certificate', $messages[0]->subject);

        // The temporary PDF copy must not linger after the send.
        $tempdir = make_temp_directory('local_educheckoutsms_core/certificate');
        $this->assertEmpty(glob($tempdir . '/*.pdf'));
    }

    /**
     * The email kill-switch suppresses the certificate email.
     *
     * @return void
     */
    public function test_email_certificate_suppressed_by_killswitch(): void {
        set_config('email_enabled', '0', 'local_educheckoutsms_core');
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user();
        $cert = \local_educheckoutsms_core\certificate\manager::issue($user->id);

        $this->assertFalse(messenger::email_certificate($cert->id));
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * Emailing an unknown certificate id reports failure without sending.
     *
     * @return void
     */
    public function test_email_certificate_unknown_returns_false(): void {
        $sink = $this->redirectEmails();

        $this->assertFalse(messenger::email_certificate(999999));
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * Issuing a certificate emails it only when the on-issue toggle is set.
     *
     * @return void
     */
    public function test_issue_auto_emails_only_when_enabled(): void {
        $user = $this->getDataGenerator()->create_user();

        // Toggle off (default): issuing sends nothing.
        $sink = $this->redirectEmails();
        \local_educheckoutsms_core\certificate\manager::issue($user->id);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();

        // Toggle on: issuing emails the certificate.
        set_config('email_certificate_on_issue', '1', 'local_educheckoutsms_core');
        $sink = $this->redirectEmails();
        \local_educheckoutsms_core\certificate\manager::issue($user->id);
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * Generates a settled-payment invoice for the email tests.
     *
     * @return \stdClass The generated invoice record.
     */
    private function make_invoice(): \stdClass {
        set_config('gst_rate', '10', 'local_educheckoutsms_core');
        set_config('invoice_business_name', 'Test Co', 'local_educheckoutsms_core');
        set_config('invoice_business_abn', '11 111 111 111', 'local_educheckoutsms_core');

        $user = $this->getDataGenerator()->create_user();
        $payment = \local_educheckoutsms_core\payment\manager::record(
            $user->id,
            110.00,
            null,
            null,
            \local_educheckoutsms_core\payment\manager::STATUS_PAID
        );

        return \local_educheckoutsms_core\invoice\manager::generate_for_payment($payment->id);
    }

    /**
     * An invoice is emailed to its buyer.
     *
     * @return void
     */
    public function test_email_invoice_sends_to_buyer(): void {
        $sink = $this->redirectEmails();
        $invoice = $this->make_invoice();

        $sent = messenger::email_invoice($invoice->id);

        $this->assertTrue($sent);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame($invoice->buyeremail, $messages[0]->to);
        $this->assertStringContainsString('tax invoice', $messages[0]->subject);

        // The temporary PDF copy must not linger after the send.
        $tempdir = make_temp_directory('local_educheckoutsms_core/invoice');
        $this->assertEmpty(glob($tempdir . '/*.pdf'));
    }

    /**
     * The email kill-switch suppresses the invoice email.
     *
     * @return void
     */
    public function test_email_invoice_suppressed_by_killswitch(): void {
        $invoice = $this->make_invoice();
        set_config('email_enabled', '0', 'local_educheckoutsms_core');
        $sink = $this->redirectEmails();

        $this->assertFalse(messenger::email_invoice($invoice->id));
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * Emailing an unknown invoice id reports failure without sending.
     *
     * @return void
     */
    public function test_email_invoice_unknown_returns_false(): void {
        $sink = $this->redirectEmails();

        $this->assertFalse(messenger::email_invoice(999999));
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * A resend uses the invoice's snapshot address, not the current profile.
     *
     * @return void
     */
    public function test_email_invoice_uses_snapshot_address(): void {
        global $DB;

        $sink = $this->redirectEmails();
        $invoice = $this->make_invoice();
        $snapshotemail = $invoice->buyeremail;

        // The buyer changes their profile email after the invoice was issued.
        $DB->set_field('user', 'email', 'changed@example.com', ['id' => $invoice->userid]);

        $this->assertTrue(messenger::email_invoice($invoice->id));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        // The invoice reaches the address recorded on it, not the new one.
        $this->assertSame($snapshotemail, $messages[0]->to);
        $this->assertNotSame('changed@example.com', $messages[0]->to);
    }
}
