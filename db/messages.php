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
 * Message provider definitions for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

// Message provider definitions for local_educheckoutsms_core.
//
// Moodle requires every message type sent via message_send() to be declared
// here before it will be delivered. Without this file the nightly task's
// admin notifications silently fail.
//
// Each provider entry maps to lang strings in lang/en/local_educheckoutsms_core.php:
// messageprovider:{name}  — the human-readable provider label shown in
// each user's notification preferences page.
//
// 'capability' restricts which users see this preference in their profile.
// Using 'moodle/site:config' means only site administrators see and receive
// the tier_overage notification — correct, since this is a billing alert.

$messageproviders = [

    // The analytics_digest provider carries the periodic outcome-analytics
    // snapshot (attendance rate, arrears, certificates, enrolments) to whoever
    // runs the site.
    //
    // Fired by classes/task/send_analytics_digest.php on its schedule, but only
    // when analytics and the digest opt-in are both on. Site administrators
    // receive it, since the figures are platform-wide operational metrics, and
    // it reports aggregates only — no learner-level personal data.
    'analytics_digest' => [
        'capability' => 'moodle/site:config',
        'defaults'   => [
            'popup' => MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_DEFAULT_ENABLED,
        ],
    ],

    // The tier_overage provider is sent when active enrolments exceed the licensed tier.
    //
    // Fired by classes/task/count_enrolments.php in two situations:
    // 1. Grace period just started (overage first detected).
    // 2. Grace period has expired (30 days have elapsed without upgrade).
    //
    // Both situations use the same provider; the subject and body differ
    // (controlled in the task via separate lang strings).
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

    // The licence_expiry provider warns administrators that a purchased term
    // pathway licence is about to lapse.
    //
    // Fired by classes/task/expire_licences.php once per term, when a licence
    // is within the configured warning window (licence_expiry_warn_days) but
    // has not yet been revoked. Site administrators receive it, since renewing
    // a licence is their responsibility.
    'licence_expiry' => [
        'capability' => 'moodle/site:config',
        'defaults'   => [
            'popup' => MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_DEFAULT_ENABLED,
        ],
    ],

    // The application_status provider tells an applicant their course
    // application has moved through the admissions workflow (under review, an
    // offer, accepted, rejected, or waitlisted). No capability is set, so it
    // reaches any learner about their own application; each user controls their
    // own delivery preference.
    'application_status' => [
        'defaults' => [
            'popup' => MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_DEFAULT_ENABLED,
        ],
    ],

    // The guardian_alert provider notifies a learner's linked guardians about
    // that learner — currently a course application status change (see
    // application_manager::notify_guardians_of_status). No capability is set, so
    // it reaches any user linked as a guardian; each controls their own delivery
    // preference. Gated upstream by the guardian portal and guardian-alert
    // switches, so it never fires unless an admin has opted in.
    'guardian_alert' => [
        'defaults' => [
            'popup' => MESSAGE_DEFAULT_ENABLED,
            'email' => MESSAGE_DEFAULT_ENABLED,
        ],
    ],

];
