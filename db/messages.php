<?php
// This file is part of EduCheckout Platform — https://educheckout.com
//
// EduCheckout Platform is proprietary software. Unauthorised copying,
// modification, distribution, or use of this software, via any medium,
// is strictly prohibited unless explicitly authorised in writing by
// Vernon Spain.
//
// @package    local_educheckout_core
// @copyright  2025 Vernon Spain (https://educheckout.com)
// @author     Vernon Spain <hello@educheckout.com>
// @license    Proprietary — see LICENSE.txt in the plugin root for full terms

defined('MOODLE_INTERNAL') || die();

// ---------------------------------------------------------------------------
// Message provider definitions for local_educheckout_core.
//
// Moodle requires every message type sent via message_send() to be declared
// here before it will be delivered. Without this file the nightly task's
// admin notifications silently fail.
//
// Each provider entry maps to lang strings in lang/en/local_educheckout_core.php:
//   messageprovider:{name}  — the human-readable provider label shown in
//                             each user's notification preferences page.
//
// 'capability' restricts which users see this preference in their profile.
// Using 'moodle/site:config' means only site administrators see and receive
// the tier_overage notification — correct, since this is a billing alert.
// ---------------------------------------------------------------------------

$messageproviders = [

    // -----------------------------------------------------------------------
    // tier_overage — sent when active enrolments exceed the licensed tier.
    //
    // Fired by classes/task/count_enrolments.php in two situations:
    //   1. Grace period just started (overage first detected).
    //   2. Grace period has expired (30 days have elapsed without upgrade).
    //
    // Both situations use the same provider; the subject and body differ
    // (controlled in the task via separate lang strings).
    // -----------------------------------------------------------------------
    'tier_overage' => [
        'capability' => 'moodle/site:config',
        'defaults'   => [
            // Default delivery preferences for this message type.
            // MESSAGE_DEFAULT_ENABLED = on by default; admins can override
            // in their own notification preferences.
            // Note: MESSAGE_DEFAULT_LOGGEDIN was removed in Moodle 4.0.
            // The modern API uses MESSAGE_DEFAULT_ENABLED only.
            'popup' => MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_DEFAULT_ENABLED,
        ],
    ],

];
