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
 * Public callbacks and helper functions for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Moodle plugin callback functions for local_educheckoutsms_core (lib.php).
//
// In Moodle 5.0, local_ plugins use lib.php for two categories of content:
//
// 1. Framework callbacks that Moodle calls by convention via
// get_plugins_with_function() — these cannot live in classes/ because
// Moodle discovers them by function name, not by class autoload.
//
// 2. Any global helper functions needed across the plugin before the
// autoloader is available.
//
// What is NOT here (by design):
// - No direct function calls to GPL storefront plugins. Integration is
// handled entirely via event observers (db/events.php + classes/observer.php).
// - No admin navigation code: admin pages use $ADMIN->add() in settings.php
// exclusively. Learner-facing links use the myprofile_navigation callback
// below (a per-user profile node, not an admin menu), so a student can reach
// their own fee and invoice pages.
// - No business logic. All logic lives in classes/ and is autoloaded.

// Moodle navigation callbacks
//
// extend_navigation_course() and extend_navigation_user() are called by
// Moodle's navigation API when building the nav tree. We return without
// action here — all EducheckoutSMS Platform navigation is admin-only and
// registered via $ADMIN->add() in settings.php.
//
// These functions must exist (even empty) to prevent PHP warnings if
// Moodle calls them via get_plugins_with_function().

/**
 * Extend the course navigation — no action required for this plugin.
 *
 * @param  \navigation_node $navigation The course navigation node.
 * @param  \stdClass        $course     The course object.
 * @param  \context_course  $context    The course context.
 * @return void
 */
function local_educheckoutsms_core_extend_navigation_course(
    \navigation_node $navigation,
    \stdClass $course,
    \context_course $context
): void {
    // Intentionally empty.
    // EducheckoutSMS Platform has no course-level navigation items.
}

/**
 * Extend the user navigation — no action required for this plugin.
 *
 * $coursecontext is typed as the base \core\context, not \context_course: when
 * the user navigation is built outside any course (for example on a profile
 * page), core's global navigation passes a system context here, which would
 * otherwise raise a TypeError before this no-op body even runs. Do not narrow
 * it back to \context_course.
 *
 * @param  \navigation_node $navigation    The user navigation node.
 * @param  \stdClass        $user          The user object.
 * @param  \context_user    $usercontext   The user context.
 * @param  \stdClass        $course        The current course.
 * @param  \core\context    $coursecontext The course context, or a system context outside any course.
 * @return void
 */
function local_educheckoutsms_core_extend_navigation_user(
    \navigation_node $navigation,
    \stdClass $user,
    \context_user $usercontext,
    \stdClass $course,
    \core\context $coursecontext
): void {
    // Intentionally empty.
    // EducheckoutSMS Platform has no user-level navigation items.
}

// Note: a legacy local_educheckoutsms_core_after_config() callback was removed here.
// Moodle 5.0 deprecates after_config callbacks (migrated to core\hook\after_config),
// and moodle-plugin-ci fails install on the resulting debugging() message. If an
// early-request licence heartbeat is needed later, implement it as a
// core\hook\after_config hook registered in db/hooks.php, not a lib.php callback.

// Enrolment sync helper (GPL storefront integration)
//
// When the GPL storefront plugin (enrol_educheckout) completes a purchase,
// it fires a standard Moodle user_enrolment_created event. The observer
// (classes/observer.php) handles that automatically.
//
// However, some storefront operations — particularly order cancellations and
// refunds — may not result in a Moodle enrolment event. For those cases,
// the GPL storefront can call local_educheckoutsms_core_sync_enrolment() if
// it chooses to do so via get_plugins_with_function(). This function is
// purely additive: it does not break anything if never called.
//
// IMPORTANT: This function deliberately contains NO direct references to
// GPL plugin classes, functions, or database tables. The GPL plugin passes
// data in; this function only writes to platform tables.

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
function local_educheckoutsms_core_sync_enrolment(
    int $userid,
    int $courseid,
    int $status,
    string $source = ''
): bool {
    global $DB;

    if ($userid <= 0 || $courseid <= 1) {
        return false;
    }

    try {
        $now    = time();
        $record = $DB->get_record(
            'local_educheckoutsms_core_enrolments',
            ['userid' => $userid, 'courseid' => $courseid],
            '*',
            IGNORE_MISSING
        );

        if ($record) {
            $DB->update_record('local_educheckoutsms_core_enrolments', (object) [
                'id'           => $record->id,
                'status'       => $status,
                'timemodified' => $now,
            ]);
        } else {
            // No existing record — create one. Pathway detection will be
            // attempted on the next nightly task run.
            $DB->insert_record('local_educheckoutsms_core_enrolments', (object) [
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
                'local_educheckoutsms_core_sync_enrolment: synced user %d / course %d / status %d from %s',
                $userid,
                $courseid,
                $status,
                $source
            ), DEBUG_DEVELOPER);
        }

        return true;
    } catch (\Throwable $e) {
        debugging(
            'local_educheckoutsms_core_sync_enrolment failed: ' . $e->getMessage(),
            DEBUG_DEVELOPER
        );
        return false;
    }
}

// Certificate verification helper
//
// Provides a public-facing URL verification entrypoint. Called by
// templates and external pages to validate a certificate code without
// requiring an authenticated session.

/**
 * Verifies a certificate verification code and returns the record if valid.
 *
 * Returns null if the code does not exist or the certificate has expired.
 * Safe to call from unauthenticated contexts — reads only, no side effects.
 *
 * @param  string        $code The verification code from the certificate.
 * @return \stdClass|null      Certificate record, or null if invalid/expired.
 */
function local_educheckoutsms_core_verify_certificate(string $code): ?\stdClass {
    global $DB;

    if (empty($code)) {
        return null;
    }

    $record = $DB->get_record(
        'local_educheckoutsms_core_certificates',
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

// Certificate file serving
//
// Serves rendered certificate PDFs stored by the certificate manager through
// pluginfile.php (never a guessable path). Access is limited to the
// certificate's owner and users who can manage certificates.

/**
 * Serves files from the EducheckoutSMS Platform file areas.
 *
 * @param  mixed     $course        The course object (unused — files are system-context).
 * @param  mixed     $cm            The course module (unused).
 * @param  \context  $context       The context the file lives in.
 * @param  string    $filearea      The requested file area.
 * @param  array     $args          The remaining URL path: [itemid, filename].
 * @param  bool      $forcedownload Whether to force a download.
 * @param  array     $options       Header options passed to send_stored_file().
 * @return bool                     False if the file could not be served.
 */
function local_educheckoutsms_core_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    global $DB, $USER;

    unset($course, $cm); // Required by the callback signature, not used here.

    $certarea        = \local_educheckoutsms_core\certificate\manager::FILEAREA;
    $templatearea    = \local_educheckoutsms_core\certificate\template_manager::FILEAREA;
    $invoicearea     = \local_educheckoutsms_core\invoice\manager::FILEAREA;
    $applicationarea = \local_educheckoutsms_core\admission\application_manager::FILEAREA;
    $documentarea    = \local_educheckoutsms_core\welfare\document_manager::FILEAREA;

    if (
        $filearea !== $certarea
        && $filearea !== $templatearea
        && $filearea !== $invoicearea
        && $filearea !== $applicationarea
        && $filearea !== $documentarea
    ) {
        return false;
    }

    require_login();

    // Vault documents are a learner's sensitive inbound files (IDs, prior
    // transcripts); the owning learner or a welfare manager may download one,
    // and only while the vault kill-switch is on — disabling it must stop
    // downloads of already stored files, not just new uploads.
    if ($filearea === $documentarea) {
        if (!\local_educheckoutsms_core\welfare\document_manager::is_enabled()) {
            return false;
        }

        $itemid   = (int) array_shift($args);
        $filename = array_pop($args);

        $document = $DB->get_record(
            \local_educheckoutsms_core\welfare\document_manager::TABLE,
            ['id' => $itemid],
            '*',
            IGNORE_MISSING
        );
        if (!$document) {
            return false;
        }

        // A welfare manager may always download. The owning learner may download
        // their own document only while learner self-service is enabled, keeping
        // this route in step with the self-service pages and nav (gated the same
        // way) — so enabling the admin vault alone never opens a learner
        // download surface for these sensitive files.
        $canmanage = has_capability('local/educheckoutsms_core:managewelfare', $context);
        $isowner = ((int) $document->userid === (int) $USER->id)
            && \local_educheckoutsms_core\welfare\welfare_manager::self_service_enabled();
        if (!$canmanage && !$isowner) {
            return false;
        }

        $file = get_file_storage()->get_file(
            $context->id,
            'local_educheckoutsms_core',
            $documentarea,
            $itemid,
            '/',
            $filename
        );
        if (!$file) {
            return false;
        }

        send_stored_file($file, DAYSECS, 0, $forcedownload, $options);

        return true;
    }

    // Supporting documents on an admission application are personal to the
    // applicant: only that applicant, or a reviewer who can manage admissions,
    // may download one.
    if ($filearea === $applicationarea) {
        $itemid   = (int) array_shift($args);
        $filename = array_pop($args);

        $application = $DB->get_record(
            \local_educheckoutsms_core\admission\application_manager::TABLE,
            ['id' => $itemid],
            '*',
            IGNORE_MISSING
        );
        if (!$application) {
            return false;
        }

        $canreview = has_capability('local/educheckoutsms_core:manageadmissions', $context);
        if ((int) $application->userid !== (int) $USER->id && !$canreview) {
            return false;
        }

        $file = get_file_storage()->get_file(
            $context->id,
            'local_educheckoutsms_core',
            $applicationarea,
            $itemid,
            '/',
            $filename
        );
        if (!$file) {
            return false;
        }

        send_stored_file($file, DAYSECS, 0, $forcedownload, $options);

        return true;
    }

    // Invoices are personal financial documents: only the buyer named on the
    // invoice, or a payment manager, may download one.
    if ($filearea === $invoicearea) {
        $itemid   = (int) array_shift($args);
        $filename = array_pop($args);

        $invoice = $DB->get_record(
            \local_educheckoutsms_core\invoice\manager::TABLE,
            ['id' => $itemid],
            '*',
            IGNORE_MISSING
        );
        if (!$invoice) {
            return false;
        }

        $canmanage = has_capability('local/educheckoutsms_core:managepayments', $context);
        if ((int) $invoice->userid !== (int) $USER->id && !$canmanage) {
            return false;
        }

        $file = get_file_storage()->get_file(
            $context->id,
            'local_educheckoutsms_core',
            $invoicearea,
            $itemid,
            '/',
            $filename
        );
        if (!$file) {
            return false;
        }

        send_stored_file($file, DAYSECS, 0, $forcedownload, $options);

        return true;
    }

    // Template images are admin-authored assets, not learner documents; only a
    // certificate manager may fetch them (e.g. the editor previewing a logo).
    if ($filearea === $templatearea) {
        require_capability('local/educheckoutsms_core:managecertificates', $context);

        $itemid   = (int) array_shift($args);
        $filename = array_pop($args);
        $filepath = empty($args) ? '/' : '/' . implode('/', $args) . '/';

        $file = get_file_storage()->get_file(
            $context->id,
            'local_educheckoutsms_core',
            $templatearea,
            $itemid,
            $filepath,
            $filename
        );
        if (!$file) {
            return false;
        }

        send_stored_file($file, DAYSECS, 0, $forcedownload, $options);

        return true;
    }

    $itemid   = (int) array_shift($args);
    $filename = array_pop($args);

    $record = $DB->get_record(
        'local_educheckoutsms_core_certificates',
        ['id' => $itemid],
        '*',
        IGNORE_MISSING
    );
    if (!$record) {
        return false;
    }

    // Only the holder or a certificate manager may download the document.
    $canmanage = has_capability('local/educheckoutsms_core:managecertificates', $context);
    if ((int) $record->userid !== (int) $USER->id && !$canmanage) {
        return false;
    }

    $file = get_file_storage()->get_file(
        $context->id,
        'local_educheckoutsms_core',
        $certarea,
        $itemid,
        '/',
        $filename
    );
    if (!$file) {
        return false;
    }

    send_stored_file($file, DAYSECS, 0, $forcedownload, $options);

    return true;
}

/**
 * Adds a learner's fee and invoice pages to their profile.
 *
 * Surfaces the "My fees" and account-statement pages (while fees are enabled)
 * and the "My invoices" page on a student's own profile, so they can reach
 * these self-service pages without an admin-only navigation node. Shown only to
 * the user viewing their own profile; a fees manager reaches any student's
 * statement from the Student accounts page instead.
 *
 * @param  \core_user\output\myprofile\tree $tree          The profile tree to add nodes to.
 * @param  \stdClass                        $user          The user whose profile is shown.
 * @param  bool                             $iscurrentuser Whether the viewer owns the profile.
 * @param  \stdClass|null                   $course        The course context, if any.
 * @return void
 */
function local_educheckoutsms_core_myprofile_navigation(
    \core_user\output\myprofile\tree $tree,
    $user,
    $iscurrentuser,
    $course
): void {
    global $USER;

    unset($user, $course); // Provided by the callback contract; not used here.

    // Only a learner's own fee and invoice pages, and only to them.
    if (!$iscurrentuser) {
        return;
    }

    $component = 'local_educheckoutsms_core';

    $category = new \core_user\output\myprofile\category(
        'local_educheckoutsms_core',
        get_string('profile_category', $component),
        null
    );
    $tree->add_category($category);

    // The fee pages are only meaningful while the fees subsystem is enabled.
    if (\local_educheckoutsms_core\fee\charge_manager::is_enabled()) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_myfees',
            get_string('myfees_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/myfees.php')
        ));
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_statement',
            get_string('statement_download', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/fee_statement.php')
        ));
    }

    $tree->add_node(new \core_user\output\myprofile\node(
        'local_educheckoutsms_core',
        'local_educheckoutsms_core_myinvoices',
        get_string('myinvoices_heading', $component),
        null,
        new moodle_url('/local/educheckoutsms_core/myinvoices.php')
    ));

    // The applications page is only meaningful while admissions are enabled.
    if (\local_educheckoutsms_core\admission\application_manager::is_enabled()) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_myapplications',
            get_string('myapplications_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/myapplications.php')
        ));
    }

    // The self-service welfare page appears only when welfare and the
    // self-service opt-in are both on.
    if (
        \local_educheckoutsms_core\welfare\welfare_manager::is_enabled()
        && \local_educheckoutsms_core\welfare\welfare_manager::self_service_enabled()
    ) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_mywelfare',
            get_string('mywelfare_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/mywelfare.php')
        ));
    }

    // The self-service documents page appears only when the vault and the
    // self-service opt-in are both on.
    if (
        \local_educheckoutsms_core\welfare\document_manager::is_enabled()
        && \local_educheckoutsms_core\welfare\welfare_manager::self_service_enabled()
    ) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_mydocuments',
            get_string('mydocuments_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/mydocuments.php')
        ));
    }

    // The guardian portal appears only when it is enabled and this user is
    // linked to at least one learner, so it never shows for non-guardians.
    if (
        \local_educheckoutsms_core\guardian\guardian_manager::is_enabled()
        && \local_educheckoutsms_core\guardian\guardian_manager::get_wards((int) $USER->id)
    ) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_guardian',
            get_string('guardian_portal', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/guardian.php')
        ));
    }

    // The My guardians node appears only when the portal is enabled and this
    // user is followed by a guardian, so a learner can see and revoke them.
    if (
        \local_educheckoutsms_core\guardian\guardian_manager::is_enabled()
        && \local_educheckoutsms_core\guardian\guardian_manager::get_guardians((int) $USER->id)
    ) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_myguardians',
            get_string('myguardians_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/myguardians.php')
        ));
    }

    // The timetable appears while timetabling is enabled; the page itself shows
    // the user's sessions (or a "nothing scheduled" note when they have none).
    if (\local_educheckoutsms_core\timetabling\schedule_manager::is_enabled()) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_mytimetable',
            get_string('mytimetable_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/mytimetable.php')
        ));
    }

    // The attendance view appears while attendance is enabled; the page itself
    // shows the user's marks (or a "nothing recorded" note when they have none).
    if (\local_educheckoutsms_core\attendance\attendance_manager::is_enabled()) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'local_educheckoutsms_core',
            'local_educheckoutsms_core_myattendance',
            get_string('myattendance_heading', $component),
            null,
            new moodle_url('/local/educheckoutsms_core/myattendance.php')
        ));
    }
}
