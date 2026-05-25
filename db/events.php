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
// Event observer registration for local_educheckout_core.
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
//   user_enrolment_created — write a new platform enrolment record
//   user_enrolment_updated — sync status changes (e.g. suspension)
//   user_enrolment_deleted — mark as withdrawn in platform records
//
// The observer class itself lives in classes/observer.php.
// ---------------------------------------------------------------------------

$observers = [

    // -----------------------------------------------------------------------
    // New enrolment created — any method, any plugin.
    // -----------------------------------------------------------------------
    [
        'eventname'  => '\core\event\user_enrolment_created',
        'callback'   => '\local_educheckout_core\observer::enrolment_created',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200, // Run after enrolment plugins have completed their work.
    ],

    // -----------------------------------------------------------------------
    // Enrolment updated — catches suspensions and re-activations.
    // -----------------------------------------------------------------------
    [
        'eventname'  => '\core\event\user_enrolment_updated',
        'callback'   => '\local_educheckout_core\observer::enrolment_updated',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200,
    ],

    // -----------------------------------------------------------------------
    // Enrolment deleted — marks the platform record as withdrawn.
    // Note: Moodle fires this when an enrolment is hard-deleted, not merely
    // suspended. Both states are handled (deleted here, suspended in updated).
    // -----------------------------------------------------------------------
    [
        'eventname'  => '\core\event\user_enrolment_deleted',
        'callback'   => '\local_educheckout_core\observer::enrolment_deleted',
        'includefile' => null,
        'internal'   => true,
        'priority'   => 200,
    ],

];
