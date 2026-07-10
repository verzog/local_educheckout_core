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
 * Central notification sender for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core;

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
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class messenger {
    /** The component these notifications and settings belong to. */
    const COMPONENT = 'local_educheckout_core';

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
