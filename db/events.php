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
 * Event observer registration for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

// Event observer registration for local_educheckoutsms_core.
//
// Strategy: listen to Moodle CORE enrolment events rather than storefront-
// specific ones. This means the platform tracks enrolments regardless of
// how they were created — GPL storefront purchase, manual enrolment, CSV
// upload, self-enrolment, or any other method.
//
// The GPL storefront plugins (enrol_educheckout etc.) fire standard Moodle
// enrolment events, so they are covered automatically without any
// modification to the GPL codebase.
//
// Events observed:
// user_enrolment_created — write a new platform enrolment record
// user_enrolment_updated — sync status changes (e.g. suspension)
// user_enrolment_deleted — mark as withdrawn in platform records
// course_completed — auto-issue a certificate when that setting is enabled
//
// The observer class itself lives in classes/observer.php.

$observers = [

    // New enrolment created — any method, any plugin.
    [
        'eventname'  => '\core\event\user_enrolment_created',
        'callback'   => '\local_educheckoutsms_core\observer::enrolment_created',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200, // Run after enrolment plugins have completed their work.
    ],

    // Enrolment updated — catches suspensions and re-activations.
    [
        'eventname'  => '\core\event\user_enrolment_updated',
        'callback'   => '\local_educheckoutsms_core\observer::enrolment_updated',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200,
    ],

    // Enrolment deleted — marks the platform record as withdrawn.
    // Note: Moodle fires this when an enrolment is hard-deleted, not merely
    // suspended. Both states are handled (deleted here, suspended in updated).
    [
        'eventname'  => '\core\event\user_enrolment_deleted',
        'callback'   => '\local_educheckoutsms_core\observer::enrolment_deleted',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200,
    ],

    // Course completed — auto-issue a certificate (gated by an admin setting).
    [
        'eventname'  => '\core\event\course_completed',
        'callback'   => '\local_educheckoutsms_core\observer::course_completed',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200,
    ],

];
