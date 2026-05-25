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
// lib.php — Moodle plugin callback functions for local_educheckout_core.
//
// In Moodle 5.0, local_ plugins use lib.php for two categories of content:
//
//   1. Framework callbacks that Moodle calls by convention via
//      get_plugins_with_function() — these cannot live in classes/ because
//      Moodle discovers them by function name, not by class autoload.
//
//   2. Any global helper functions needed across the plugin before the
//      autoloader is available.
//
// What is NOT here (by design):
//   - No direct function calls to GPL storefront plugins. Integration is
//     handled entirely via event observers (db/events.php + classes/observer.php).
//   - No custom navigation code. Admin navigation uses $ADMIN->add() in
//     settings.php exclusively.
//   - No business logic. All logic lives in classes/ and is autoloaded.
// ---------------------------------------------------------------------------


// ---------------------------------------------------------------------------
// Moodle navigation callbacks
//
// extend_navigation_course() and extend_navigation_user() are called by
// Moodle's navigation API when building the nav tree. We return without
// action here — all EduCheckout Platform navigation is admin-only and
// registered via $ADMIN->add() in settings.php.
//
// These functions must exist (even empty) to prevent PHP warnings if
// Moodle calls them via get_plugins_with_function().
// ---------------------------------------------------------------------------

/**
 * Extend the course navigation — no action required for this plugin.
 *
 * @param  \navigation_node $navigation The course navigation node.
 * @param  \stdClass        $course     The course object.
 * @param  \context_course  $context    The course context.
 * @return void
 */
function local_educheckout_core_extend_navigation_course(
    \navigation_node $navigation,
    \stdClass $course,
    \context_course $context
) : void {
    // Intentionally empty.
    // EduCheckout Platform has no course-level navigation items.
}

/**
 * Extend the user navigation — no action required for this plugin.
 *
 * @param  \navigation_node $navigation The user navigation node.
 * @param  \stdClass        $user       The user object.
 * @param  \context_user    $usercontext The user context.
 * @param  \stdClass        $course     The current course.
 * @param  \context_course  $coursecontext The course context.
 * @return void
 */
function local_educheckout_core_extend_navigation_user(
    \navigation_node $navigation,
    \stdClass $user,
    \context_user $usercontext,
    \stdClass $course,
    \context_course $coursecontext
) : void {
    // Intentionally empty.
    // EduCheckout Platform has no user-level navigation items.
}


// ---------------------------------------------------------------------------
// After-config hook
//
// local_educheckout_core_after_config() is called by Moodle after config.php
// has been loaded, on every page request. Keep this extremely lightweight —
// it runs on every single page load for every user.
//
// Current use: none. Reserved for future licence heartbeat checks that need
// to run early in the request lifecycle before the page is rendered.
// ---------------------------------------------------------------------------

/**
 * Called after Moodle's config.php is loaded, on every page request.
 *
 * @return void
 */
function local_educheckout_core_after_config() : void
{
    // Intentionally empty for now.
    // Future: lightweight licence validity check (max once per hour via
    // cache, never on every request).
}


// ---------------------------------------------------------------------------
// Enrolment sync helper (GPL storefront integration)
//
// When the GPL storefront plugin (enrol_educheckout) completes a purchase,
// it fires a standard Moodle user_enrolment_created event. The observer
// (classes/observer.php) handles that automatically.
//
// However, some storefront operations — particularly order cancellations and
// refunds — may not result in a Moodle enrolment event. For those cases,
// the GPL storefront can call local_educheckout_core_sync_enrolment() if
// it chooses to do so via get_plugins_with_function(). This function is
// purely additive: it does not break anything if never called.
//
// IMPORTANT: This function deliberately contains NO direct references to
// GPL plugin classes, functions, or database tables. The GPL plugin passes
// data in; this function only writes to platform tables.
// ---------------------------------------------------------------------------

/**
 * Syncs a single enrolment state from an external source into the platform.
 *
 * Called optionally by the GPL storefront or any other enrolment plugin that
 * wants to explicitly notify the platform of a state change. All parameters
 * are plain PHP scalars — no GPL types are referenced.
 *
 * @param  int    $userid    Moodle user ID.
 * @param  int    $courseid  Moodle course ID.
 * @param  int    $status    0 = active, 1 = suspended, 2 = withdrawn.
 * @param  string $source    Identifying string for the caller, e.g. 'enrol_educheckout'.
 *                           Used in debug logging only.
 * @return bool              True on success, false on failure.
 */
function local_educheckout_core_sync_enrolment(
    int $userid,
    int $courseid,
    int $status,
    string $source = ''
) : bool {
    global $DB;

    if ($userid <= 0 || $courseid <= 1) {
        return false;
    }

    try {
        $now    = time();
        $record = $DB->get_record(
            'educheckout_core_enrolments',
            ['userid' => $userid, 'courseid' => $courseid],
            '*',
            IGNORE_MISSING
        );

        if ($record) {
            $DB->update_record('educheckout_core_enrolments', (object) [
                'id'           => $record->id,
                'status'       => $status,
                'timemodified' => $now,
            ]);
        }
        else {
            // No existing record — create one. Pathway detection will be
            // attempted on the next nightly task run.
            $DB->insert_record('educheckout_core_enrolments', (object) [
                'userid'       => $userid,
                'courseid'     => $courseid,
                'pathway'      => null,
                'status'       => $status,
                'timecreated'  => $now,
                'timemodified' => $now,
                'timestart'    => 0,
                'timeend'      => 0,
            ]);
        }

        if (!empty($source)) {
            debugging(sprintf(
                'local_educheckout_core_sync_enrolment: synced user %d / course %d / status %d from %s',
                $userid,
                $courseid,
                $status,
                $source
            ), DEBUG_DEVELOPER);
        }

        return true;
    }
    catch (\Throwable $e) {
        debugging(
            'local_educheckout_core_sync_enrolment failed: ' . $e->getMessage(),
            DEBUG_DEVELOPER
        );
        return false;
    }
}


// ---------------------------------------------------------------------------
// Certificate verification helper
//
// Provides a public-facing URL verification entrypoint. Called by
// templates and external pages to validate a certificate code without
// requiring an authenticated session.
// ---------------------------------------------------------------------------

/**
 * Verifies a certificate verification code and returns the record if valid.
 *
 * Returns null if the code does not exist or the certificate has expired.
 * Safe to call from unauthenticated contexts — reads only, no side effects.
 *
 * @param  string        $code The verification code from the certificate.
 * @return \stdClass|null      Certificate record, or null if invalid/expired.
 */
function local_educheckout_core_verify_certificate(string $code) : ?\stdClass
{
    global $DB;

    if (empty($code)) {
        return null;
    }

    $record = $DB->get_record(
        'educheckout_core_certificates',
        ['code' => $code],
        '*',
        IGNORE_MISSING
    );

    if (!$record) {
        return null;
    }

    // Check expiry — null timeexpiry means it never expires.
    if (!empty($record->timeexpiry) && $record->timeexpiry < time()) {
        return null;
    }

    return $record;
}
