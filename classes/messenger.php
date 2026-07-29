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
 * Central notification sender for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core;

/**
 * Sends platform notifications through Moodle's message API.
 *
 * Every outbound notification the platform raises — tier-overage alerts,
 * licence-expiry warnings, and so on — goes through here, so the
 * email_enabled kill-switch (CLAUDE.md §8) and the configured sender name are
 * honoured in exactly one place. Callers pass a declared message provider name
 * (see db/messages.php) and a plain-text body; the HTML part is derived from
 * it. Delivery channel and per-user preferences remain Moodle's job.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class messenger {
    /** The component these notifications and settings belong to. */
    const COMPONENT = 'local_educheckoutsms_core';

    /**
     * Whether the platform may send notifications at all.
     *
     * This is the communication kill-switch: when the admin unticks
     * email_enabled, no platform notification is dispatched. Unset (fresh
     * install) counts as enabled, matching the setting's default.
     *
     * @return bool True when notifications are enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config(self::COMPONENT, 'email_enabled') !== '0';
    }

    /**
     * Sends a notification to one user, unless the kill-switch is off.
     *
     * @param  \stdClass $user     The recipient user record.
     * @param  string    $provider The declared message provider name (db/messages.php).
     * @param  string    $subject  The notification subject, plain text.
     * @param  string    $body     The notification body, plain text.
     * @return bool                 True if the message was handed to Moodle for delivery.
     */
    public static function notify_user(\stdClass $user, string $provider, string $subject, string $body): bool {
        if (!self::is_enabled()) {
            return false;
        }

        $message                    = new \core\message\message();
        $message->component         = self::COMPONENT;
        $message->name              = $provider;
        $message->userfrom          = self::sender();
        $message->userto            = $user;
        $message->subject           = $subject;
        $message->fullmessage       = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml   = text_to_html($body);
        $message->smallmessage      = $subject;
        $message->notification      = 1;

        return message_send($message) !== false;
    }

    /**
     * Sends a notification to every site administrator.
     *
     * Used for billing and licensing alerts that concern whoever runs the site.
     * Returns the number of admins the message was dispatched to (0 when the
     * kill-switch is off), so a caller can trace how far a run reached.
     *
     * @param  string $provider The declared message provider name (db/messages.php).
     * @param  string $subject  The notification subject, plain text.
     * @param  string $body     The notification body, plain text.
     * @return int              The number of administrators notified.
     */
    public static function notify_admins(string $provider, string $subject, string $body): int {
        if (!self::is_enabled()) {
            return 0;
        }

        $sent = 0;
        foreach (get_admins() as $admin) {
            if (self::notify_user($admin, $provider, $subject, $body)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Emails an issued certificate to its recipient as a PDF attachment.
     *
     * The layout is preserved because the certificate travels as its rendered
     * PDF — email clients never re-render it — with a short plain-text body and
     * a verification link. Honours the email_enabled kill-switch. Returns false
     * (rather than throwing) when it cannot send, so a caller on the issue path
     * is never broken by a mail failure.
     *
     * @param  int  $certid The certificate record id.
     * @return bool          True if the email was handed to Moodle for delivery.
     */
    public static function email_certificate(int $certid): bool {
        global $CFG, $DB, $SITE;

        if (!self::is_enabled()) {
            return false;
        }

        $cert = $DB->get_record(
            'local_educheckoutsms_core_certificates',
            ['id' => $certid],
            '*',
            IGNORE_MISSING
        );
        if (!$cert) {
            return false;
        }

        $user = \core_user::get_user($cert->userid);
        if (!$user || empty($user->email)) {
            return false;
        }

        $file = \local_educheckoutsms_core\certificate\manager::get_file($certid);
        if (!$file) {
            return false;
        }

        // Moodle attaches a file to an email by a dataroot-relative path, so copy
        // the stored PDF into a temp directory (under dataroot) and pass that
        // path — the same approach the core certificate modules use.
        $tempdir  = make_temp_directory('local_educheckoutsms_core/certificate');
        $temppath = $tempdir . '/' . $file->get_filename();
        $file->copy_content_to($temppath);
        $relpath  = str_replace($CFG->dataroot . '/', '', $temppath);

        $sitename = format_string($SITE->fullname);
        $body = get_string('email_certificate_body', self::COMPONENT, (object) [
            'holder'    => fullname($user),
            'verifyurl' => (new \moodle_url('/local/educheckoutsms_core/verify.php', ['code' => $cert->code]))->out(false),
            'site'      => $sitename,
        ]);

        try {
            return email_to_user(
                $user,
                self::sender(),
                get_string('email_certificate_subject', self::COMPONENT, $sitename),
                $body,
                text_to_html($body),
                $relpath,
                $file->get_filename()
            );
        } finally {
            // Remove the temporary PDF once the send attempt is done: it carries
            // holder and course data, so leaving it would let copies accumulate in
            // the temp area and outlive the privacy erasure, which only clears the
            // canonical file-area copy.
            if (file_exists($temppath)) {
                unlink($temppath);
            }
        }
    }

    /**
     * Emails a generated tax invoice to the buyer as a PDF attachment.
     *
     * The invoice travels as its rendered PDF so its layout survives mailing,
     * with a short plain-text body. Honours the email_enabled kill-switch and
     * returns false (rather than throwing) when it cannot send, so a caller on
     * the generation path is never broken by a mail failure.
     *
     * @param  int  $invoiceid The invoice record id.
     * @return bool             True if the email was handed to Moodle for delivery.
     */
    public static function email_invoice(int $invoiceid): bool {
        global $CFG, $SITE;

        if (!self::is_enabled()) {
            return false;
        }

        $invoice = \local_educheckoutsms_core\invoice\manager::get($invoiceid);
        if (!$invoice) {
            return false;
        }

        $user = \core_user::get_user($invoice->userid);
        if (!$user) {
            return false;
        }

        // A tax invoice is a fixed legal record, so it must reach the name and
        // address captured on it, not the buyer's current profile (which may have
        // changed since issue). Send to a clone carrying the invoice snapshot; the
        // clone keeps the buyer's mail preferences but overrides the identity.
        $buyeremail = trim((string) $invoice->buyeremail);
        if ($buyeremail === '') {
            return false;
        }
        $buyername = trim((string) $invoice->buyername);
        $recipient = clone $user;
        $recipient->email = $buyeremail;
        if ($buyername !== '') {
            $recipient->firstname = $buyername;
            $recipient->lastname  = '';
        }

        $file = \local_educheckoutsms_core\invoice\manager::get_file($invoiceid);
        if (!$file) {
            return false;
        }

        // Moodle attaches a file to an email by a dataroot-relative path, so copy
        // the stored PDF into a temp directory (under dataroot) and pass that path.
        $tempdir  = make_temp_directory('local_educheckoutsms_core/invoice');
        $temppath = $tempdir . '/' . $file->get_filename();
        $file->copy_content_to($temppath);
        $relpath  = str_replace($CFG->dataroot . '/', '', $temppath);

        $sitename = format_string($SITE->fullname);
        $body = get_string('email_invoice_body', self::COMPONENT, (object) [
            'buyer'  => $buyername !== '' ? $buyername : fullname($user),
            'number' => $invoice->invoicenumber,
            'site'   => $sitename,
        ]);

        try {
            return email_to_user(
                $recipient,
                self::sender(),
                get_string('email_invoice_subject', self::COMPONENT, $sitename),
                $body,
                text_to_html($body),
                $relpath,
                $file->get_filename()
            );
        } finally {
            // Remove the temporary PDF once the send attempt is done: it carries
            // the buyer's name, so leaving it would let copies accumulate in the
            // temp area and outlive the privacy erasure, which only clears the
            // canonical file-area copy.
            if (file_exists($temppath)) {
                unlink($temppath);
            }
        }
    }

    /**
     * Returns the user notifications are sent from.
     *
     * The no-reply user carries the outbound address; when email_fromname is
     * configured its display name is overridden on a clone so the shared
     * no-reply record is never mutated.
     *
     * @return \stdClass The sender user record.
     */
    private static function sender(): \stdClass {
        $noreply = \core_user::get_noreply_user();

        $fromname = get_config(self::COMPONENT, 'email_fromname');
        if (is_string($fromname) && trim($fromname) !== '') {
            $noreply = clone $noreply;
            $noreply->firstname = trim($fromname);
            $noreply->lastname  = '';
        }

        return $noreply;
    }
}
