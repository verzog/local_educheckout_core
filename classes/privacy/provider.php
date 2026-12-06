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
 * Privacy API provider for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API provider for EducheckoutSMS Platform core.
 *
 * Implements the full Moodle Privacy API to comply with the
 * Australian Privacy Principles (APP) and GDPR.
 *
 * Tables in scope:
 *   - mdl_local_educheckoutsms_core_users     (extended identity fields)
 *   - mdl_local_educheckoutsms_core_enrolments (enrolment envelope records)
 *   - mdl_local_educheckoutsms_core_payments   (Stripe transaction ledger)
 *   - mdl_local_educheckoutsms_core_invoices   (tax invoices for settled payments)
 *   - mdl_local_educheckoutsms_core_charges    (student fee charges / dues)
 *   - mdl_local_educheckoutsms_core_allocations (payments applied to a student's charges)
 *   - mdl_local_educheckoutsms_core_certificates (certificate issuance log)
 *   - mdl_local_educheckoutsms_core_certtemplates (only the authoring admin's
 *     usermodified reference; the template content itself is site configuration)
 *   - mdl_local_educheckoutsms_core_applications (course applications; the
 *     applicant's data by userid, plus the reviewing actor's usermodified)
 *   - mdl_local_educheckoutsms_core_welfare (a learner's welfare profile —
 *     emergency contacts and medical/dietary needs; sensitive
 *     special-category data by userid, plus the editing actor's usermodified)
 *   - mdl_local_educheckoutsms_core_documents (metadata for a learner's inbound
 *     vault documents by userid, plus the uploading actor's usermodified; the
 *     stored files live in the welfaredocument file area)
 *
 * Explicitly out of scope — the outcome-analytics subsystem (the analytics
 * dashboard, the scheduled digest, and the CSV export) stores no data of its
 * own: it derives site-wide aggregate figures from the tables above at read
 * time and never persists or transmits a learner-level record. The digest
 * emails administrators only those aggregates. It therefore contributes no
 * metadata item — there is nothing to export or delete for a user (their
 * underlying marks, charges, and enrolments are already covered above).
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider
{
    // Metadata — describes what personal data this plugin stores.

    /**
     * Returns metadata describing the personal data stored by this plugin.
     *
     * @param  collection $collection The metadata collection to populate.
     * @return collection             The populated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_educheckoutsms_core_users',
            [
                'userid'       => 'privacy:metadata:educheckoutsms_core_users:userid',
                'pathway'      => 'privacy:metadata:educheckoutsms_core_users:pathway',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_users:created',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_users:modified',
            ],
            'privacy:metadata:educheckoutsms_core_users'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_payments',
            [
                'userid'            => 'privacy:metadata:educheckoutsms_core_payments:userid',
                'stripe_payment_id' => 'privacy:metadata:educheckoutsms_core_payments:stripe_payment_id',
                'amount'            => 'privacy:metadata:educheckoutsms_core_payments:amount',
                'gst'               => 'privacy:metadata:educheckoutsms_core_payments:gst',
                'currency'          => 'privacy:metadata:educheckoutsms_core_payments:currency',
                'status'            => 'privacy:metadata:educheckoutsms_core_payments:status',
                'pathway'           => 'privacy:metadata:educheckoutsms_core_payments:pathway',
                'purpose'           => 'privacy:metadata:educheckoutsms_core_payments:purpose',
                'timecreated'       => 'privacy:metadata:educheckoutsms_core_payments:timecreated',
                'timemodified'      => 'privacy:metadata:educheckoutsms_core_payments:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_payments'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_invoices',
            [
                'userid'        => 'privacy:metadata:educheckoutsms_core_invoices:userid',
                'paymentid'     => 'privacy:metadata:educheckoutsms_core_invoices:paymentid',
                'invoicenumber' => 'privacy:metadata:educheckoutsms_core_invoices:invoicenumber',
                'buyername'     => 'privacy:metadata:educheckoutsms_core_invoices:buyername',
                'buyeremail'    => 'privacy:metadata:educheckoutsms_core_invoices:buyeremail',
                'amount'        => 'privacy:metadata:educheckoutsms_core_invoices:amount',
                'gst'           => 'privacy:metadata:educheckoutsms_core_invoices:gst',
                'currency'      => 'privacy:metadata:educheckoutsms_core_invoices:currency',
                'pathway'       => 'privacy:metadata:educheckoutsms_core_invoices:pathway',
                'timecreated'   => 'privacy:metadata:educheckoutsms_core_invoices:timecreated',
            ],
            'privacy:metadata:educheckoutsms_core_invoices'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_charges',
            [
                'userid'       => 'privacy:metadata:educheckoutsms_core_charges:userid',
                'amount'       => 'privacy:metadata:educheckoutsms_core_charges:amount',
                'description'  => 'privacy:metadata:educheckoutsms_core_charges:description',
                'pathway'      => 'privacy:metadata:educheckoutsms_core_charges:pathway',
                'courseid'     => 'privacy:metadata:educheckoutsms_core_charges:courseid',
                'feestructureid' => 'privacy:metadata:educheckoutsms_core_charges:feestructureid',
                'duedate'      => 'privacy:metadata:educheckoutsms_core_charges:duedate',
                'status'       => 'privacy:metadata:educheckoutsms_core_charges:status',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_charges:timecreated',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_charges:timemodified',
                'usermodified' => 'privacy:metadata:educheckoutsms_core_charges:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_charges'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_allocations',
            [
                'paymentid'   => 'privacy:metadata:educheckoutsms_core_allocations:paymentid',
                'chargeid'    => 'privacy:metadata:educheckoutsms_core_allocations:chargeid',
                'amount'      => 'privacy:metadata:educheckoutsms_core_allocations:amount',
                'timecreated' => 'privacy:metadata:educheckoutsms_core_allocations:timecreated',
            ],
            'privacy:metadata:educheckoutsms_core_allocations'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_stripe_events',
            [
                'eventid'     => 'privacy:metadata:educheckoutsms_core_stripe_events:eventid',
                'eventtype'   => 'privacy:metadata:educheckoutsms_core_stripe_events:eventtype',
                'paymentid'   => 'privacy:metadata:educheckoutsms_core_stripe_events:paymentid',
                'timecreated' => 'privacy:metadata:educheckoutsms_core_stripe_events:timecreated',
            ],
            'privacy:metadata:educheckoutsms_core_stripe_events'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_enrolments',
            [
                'userid'       => 'privacy:metadata:educheckoutsms_core_enrolments:userid',
                'courseid'     => 'privacy:metadata:educheckoutsms_core_enrolments:courseid',
                'pathway'      => 'privacy:metadata:educheckoutsms_core_enrolments:pathway',
                'status'       => 'privacy:metadata:educheckoutsms_core_enrolments:status',
                'timestart'    => 'privacy:metadata:educheckoutsms_core_enrolments:timestart',
                'timeend'      => 'privacy:metadata:educheckoutsms_core_enrolments:timeend',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_enrolments:timecreated',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_enrolments:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_enrolments'
        );

        $collection->add_database_table(
            'local_educheckoutsms_core_certificates',
            [
                'userid'      => 'privacy:metadata:educheckoutsms_core_certificates:userid',
                'courseid'    => 'privacy:metadata:educheckoutsms_core_certificates:courseid',
                'pathway'     => 'privacy:metadata:educheckoutsms_core_certificates:pathway',
                'templateid'  => 'privacy:metadata:educheckoutsms_core_certificates:templateid',
                'code'        => 'privacy:metadata:educheckoutsms_core_certificates:code',
                'timecreated' => 'privacy:metadata:educheckoutsms_core_certificates:timecreated',
                'timeexpiry'  => 'privacy:metadata:educheckoutsms_core_certificates:timeexpiry',
            ],
            'privacy:metadata:educheckoutsms_core_certificates'
        );

        // Only the authoring admin's identity is personal data here; the
        // template body and styling are site configuration, not user data.
        $collection->add_database_table(
            'local_educheckoutsms_core_certtemplates',
            [
                'usermodified' => 'privacy:metadata:educheckoutsms_core_certtemplates:usermodified',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_certtemplates:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_certtemplates'
        );

        // Only the authoring admin's identity is personal data here; the fee
        // structure itself is site configuration, not learner data.
        $collection->add_database_table(
            'local_educheckoutsms_core_feestructures',
            [
                'usermodified' => 'privacy:metadata:educheckoutsms_core_feestructures:usermodified',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_feestructures:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_feestructures'
        );

        // A bookable resource is site configuration; only the authoring
        // reference (usermodified) is personal data.
        $collection->add_database_table(
            'local_educheckoutsms_core_resources',
            [
                'usermodified' => 'privacy:metadata:educheckoutsms_core_resources:usermodified',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_resources:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_resources'
        );

        // A scheduled session is timetable configuration (resource + time), not
        // learner data; only the authoring reference is personal data.
        $collection->add_database_table(
            'local_educheckoutsms_core_sessions',
            [
                'usermodified' => 'privacy:metadata:educheckoutsms_core_sessions:usermodified',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_sessions:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_sessions'
        );

        // An applied adjustment records a reduction or fee on a student's
        // charge, so it is that student's financial data (linked by chargeid).
        $collection->add_database_table(
            'local_educheckoutsms_core_adjustments',
            [
                'chargeid'     => 'privacy:metadata:educheckoutsms_core_adjustments:chargeid',
                'type'         => 'privacy:metadata:educheckoutsms_core_adjustments:type',
                'amount'       => 'privacy:metadata:educheckoutsms_core_adjustments:amount',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_adjustments:timecreated',
                'usermodified' => 'privacy:metadata:educheckoutsms_core_adjustments:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_adjustments'
        );

        // Only the authoring admin's identity is personal data here; the rule
        // itself is site configuration, not learner data.
        $collection->add_database_table(
            'local_educheckoutsms_core_adjustrules',
            [
                'usermodified' => 'privacy:metadata:educheckoutsms_core_adjustrules:usermodified',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_adjustrules:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_adjustrules'
        );

        // Only the setting admin's identity is personal data here; the course
        // capacity itself is site configuration, not learner data.
        $collection->add_database_table(
            'local_educheckoutsms_core_admissioncaps',
            [
                'usermodified' => 'privacy:metadata:educheckoutsms_core_admissioncaps:usermodified',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_admissioncaps:timemodified',
            ],
            'privacy:metadata:educheckoutsms_core_admissioncaps'
        );

        // An application is the applicant's own request to enrol, so it is that
        // learner's personal data (userid). The usermodified is whoever last
        // changed the workflow status — the applicant on a self-withdrawal, or a
        // reviewer acting on someone else's application.
        $collection->add_database_table(
            'local_educheckoutsms_core_applications',
            [
                'userid'        => 'privacy:metadata:educheckoutsms_core_applications:userid',
                'courseid'      => 'privacy:metadata:educheckoutsms_core_applications:courseid',
                'pathway'       => 'privacy:metadata:educheckoutsms_core_applications:pathway',
                'status'        => 'privacy:metadata:educheckoutsms_core_applications:status',
                'message'       => 'privacy:metadata:educheckoutsms_core_applications:message',
                'timecreated'   => 'privacy:metadata:educheckoutsms_core_applications:timecreated',
                'timemodified'  => 'privacy:metadata:educheckoutsms_core_applications:timemodified',
                'timesubmitted' => 'privacy:metadata:educheckoutsms_core_applications:timesubmitted',
                'usermodified'  => 'privacy:metadata:educheckoutsms_core_applications:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_applications'
        );

        // A guardian link joins two users — the guardian and the learner they
        // follow — so it is personal data for both. The usermodified is the
        // admin who created or last changed the link.
        $collection->add_database_table(
            'local_educheckoutsms_core_guardians',
            [
                'guardianid'    => 'privacy:metadata:educheckoutsms_core_guardians:guardianid',
                'learnerid'     => 'privacy:metadata:educheckoutsms_core_guardians:learnerid',
                'relationship'  => 'privacy:metadata:educheckoutsms_core_guardians:relationship',
                'consentstatus' => 'privacy:metadata:educheckoutsms_core_guardians:consentstatus',
                'timecreated'   => 'privacy:metadata:educheckoutsms_core_guardians:timecreated',
                'timemodified'  => 'privacy:metadata:educheckoutsms_core_guardians:timemodified',
                'usermodified'  => 'privacy:metadata:educheckoutsms_core_guardians:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_guardians'
        );

        // A guardian arrears alert records that a guardian was notified about a
        // learner's overdue charge — personal data for both the guardian named
        // in it and the learner it is about.
        $collection->add_database_table(
            'local_educheckoutsms_core_guardianalerts',
            [
                'guardianid'  => 'privacy:metadata:educheckoutsms_core_guardianalerts:guardianid',
                'learnerid'   => 'privacy:metadata:educheckoutsms_core_guardianalerts:learnerid',
                'chargeid'    => 'privacy:metadata:educheckoutsms_core_guardianalerts:chargeid',
                'timecreated' => 'privacy:metadata:educheckoutsms_core_guardianalerts:timecreated',
            ],
            'privacy:metadata:educheckoutsms_core_guardianalerts'
        );

        // An attendance mark records whether a learner attended a session, so it
        // is that learner's personal data (userid). The usermodified is whoever
        // took or last changed the mark.
        $collection->add_database_table(
            'local_educheckoutsms_core_attendance',
            [
                'sessionid'    => 'privacy:metadata:educheckoutsms_core_attendance:sessionid',
                'userid'       => 'privacy:metadata:educheckoutsms_core_attendance:userid',
                'status'       => 'privacy:metadata:educheckoutsms_core_attendance:status',
                'remarks'      => 'privacy:metadata:educheckoutsms_core_attendance:remarks',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_attendance:timecreated',
                'timemodified' => 'privacy:metadata:educheckoutsms_core_attendance:timemodified',
                'usermodified' => 'privacy:metadata:educheckoutsms_core_attendance:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_attendance'
        );

        // An absence alert records that a guardian was notified about a
        // learner's absence — personal data for both the guardian named in it
        // and the learner it is about.
        $collection->add_database_table(
            'local_educheckoutsms_core_absencealerts',
            [
                'guardianid'   => 'privacy:metadata:educheckoutsms_core_absencealerts:guardianid',
                'learnerid'    => 'privacy:metadata:educheckoutsms_core_absencealerts:learnerid',
                'attendanceid' => 'privacy:metadata:educheckoutsms_core_absencealerts:attendanceid',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_absencealerts:timecreated',
            ],
            'privacy:metadata:educheckoutsms_core_absencealerts'
        );

        // A welfare profile holds a learner's emergency contacts and medical,
        // allergy, and dietary needs — sensitive (special-category) personal
        // data about that learner (userid). The usermodified is whoever created
        // or last changed the profile (an admin, or the learner themselves).
        $collection->add_database_table(
            'local_educheckoutsms_core_welfare',
            [
                'userid'            => 'privacy:metadata:educheckoutsms_core_welfare:userid',
                'emergencyname'     => 'privacy:metadata:educheckoutsms_core_welfare:emergencyname',
                'emergencyphone'    => 'privacy:metadata:educheckoutsms_core_welfare:emergencyphone',
                'emergencyrelation' => 'privacy:metadata:educheckoutsms_core_welfare:emergencyrelation',
                'altname'           => 'privacy:metadata:educheckoutsms_core_welfare:altname',
                'altphone'          => 'privacy:metadata:educheckoutsms_core_welfare:altphone',
                'altrelation'       => 'privacy:metadata:educheckoutsms_core_welfare:altrelation',
                'medical'           => 'privacy:metadata:educheckoutsms_core_welfare:medical',
                'allergies'         => 'privacy:metadata:educheckoutsms_core_welfare:allergies',
                'dietary'           => 'privacy:metadata:educheckoutsms_core_welfare:dietary',
                'doctorname'        => 'privacy:metadata:educheckoutsms_core_welfare:doctorname',
                'doctorphone'       => 'privacy:metadata:educheckoutsms_core_welfare:doctorphone',
                'notes'             => 'privacy:metadata:educheckoutsms_core_welfare:notes',
                'timecreated'       => 'privacy:metadata:educheckoutsms_core_welfare:timecreated',
                'timemodified'      => 'privacy:metadata:educheckoutsms_core_welfare:timemodified',
                'usermodified'      => 'privacy:metadata:educheckoutsms_core_welfare:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_welfare'
        );

        // A vault document is a file a learner supplied (an ID, a prior
        // transcript) with its metadata — the learner it belongs to (userid),
        // a category, the file name, and an optional description. The stored
        // file itself is held in the welfaredocument file area. Sensitive
        // personal data; the uploader is recorded in usermodified.
        $collection->add_database_table(
            'local_educheckoutsms_core_documents',
            [
                'userid'       => 'privacy:metadata:educheckoutsms_core_documents:userid',
                'doctype'      => 'privacy:metadata:educheckoutsms_core_documents:doctype',
                'filename'     => 'privacy:metadata:educheckoutsms_core_documents:filename',
                'description'  => 'privacy:metadata:educheckoutsms_core_documents:description',
                'timecreated'  => 'privacy:metadata:educheckoutsms_core_documents:timecreated',
                'usermodified' => 'privacy:metadata:educheckoutsms_core_documents:usermodified',
            ],
            'privacy:metadata:educheckoutsms_core_documents'
        );

        // The outcome-analytics subsystem (dashboard, scheduled digest, CSV
        // export) adds no metadata item on purpose: it computes site-wide
        // aggregates from the tables above at read time and stores nothing, so
        // there is no analytics record to export or delete for a user.

        return $collection;
    }

    // Context discovery — find contexts that contain data for a given user.

    /**
     * Get the list of contexts that contain personal data for the given user.
     *
     * EducheckoutSMS Platform stores all data at CONTEXT_SYSTEM level.
     *
     * @param  int         $userid The Moodle user ID.
     * @return contextlist         The list of contexts.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        // All EducheckoutSMS core data lives in the system context. A user has
        // data here if they appear in any of the plugin's backing tables.
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                 WHERE ctx.contextlevel = :contextlevel
                   AND (EXISTS (SELECT 1 FROM {local_educheckoutsms_core_users} u WHERE u.userid = :userid1)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_enrolments} e WHERE e.userid = :userid2)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_payments} p WHERE p.userid = :userid3)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_invoices} i WHERE i.userid = :userid4)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_charges} ch WHERE ch.userid = :userid5)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_charges} chm WHERE chm.usermodified = :userid6)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_certificates} c WHERE c.userid = :userid7)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_certtemplates} t WHERE t.usermodified = :userid8)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_feestructures} fs WHERE fs.usermodified = :userid9)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_adjustrules} ar WHERE ar.usermodified = :userid10)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_adjustments} adj WHERE adj.usermodified = :userid11)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_applications} ap WHERE ap.userid = :userid12)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_applications} apm WHERE apm.usermodified = :userid13)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_admissioncaps} cap WHERE cap.usermodified = :userid14)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_guardians} gg WHERE gg.guardianid = :userid15)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_guardians} gl WHERE gl.learnerid = :userid16)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_guardians} gm WHERE gm.usermodified = :userid17)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_guardianalerts} ga WHERE ga.guardianid = :userid18)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_guardianalerts} gal WHERE gal.learnerid = :userid19)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_resources} res WHERE res.usermodified = :userid20)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_sessions} ses WHERE ses.usermodified = :userid21)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_attendance} att WHERE att.userid = :userid22)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_attendance} attm WHERE attm.usermodified = :userid23)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_absencealerts} aba WHERE aba.guardianid = :userid24)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_absencealerts} abl WHERE abl.learnerid = :userid25)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_welfare} wf WHERE wf.userid = :userid26)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_welfare} wfm WHERE wfm.usermodified = :userid27)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_documents} dc WHERE dc.userid = :userid28)
                     OR EXISTS (SELECT 1 FROM {local_educheckoutsms_core_documents} dcm WHERE dcm.usermodified = :userid29))";

        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_SYSTEM,
            'userid1'      => $userid,
            'userid2'      => $userid,
            'userid3'      => $userid,
            'userid4'      => $userid,
            'userid5'      => $userid,
            'userid6'      => $userid,
            'userid7'      => $userid,
            'userid8'      => $userid,
            'userid9'      => $userid,
            'userid10'     => $userid,
            'userid11'     => $userid,
            'userid12'     => $userid,
            'userid13'     => $userid,
            'userid14'     => $userid,
            'userid15'     => $userid,
            'userid16'     => $userid,
            'userid17'     => $userid,
            'userid18'     => $userid,
            'userid19'     => $userid,
            'userid20'     => $userid,
            'userid21'     => $userid,
            'userid22'     => $userid,
            'userid23'     => $userid,
            'userid24'     => $userid,
            'userid25'     => $userid,
            'userid26'     => $userid,
            'userid27'     => $userid,
            'userid28'     => $userid,
            'userid29'     => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a given context.
     *
     * @param userlist $userlist The userlist to populate.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();

        if (!($context instanceof \context_system)) {
            return;
        }

        $sql = "SELECT userid FROM {local_educheckoutsms_core_users}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT userid FROM {local_educheckoutsms_core_enrolments}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT userid FROM {local_educheckoutsms_core_payments}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT userid FROM {local_educheckoutsms_core_invoices}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT userid FROM {local_educheckoutsms_core_charges}";
        $userlist->add_from_sql('userid', $sql, []);

        // Admins who assessed or changed another student's charge appear via
        // usermodified; skip the 0 placeholder used when none is recorded.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_charges} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        $sql = "SELECT userid FROM {local_educheckoutsms_core_certificates}";
        $userlist->add_from_sql('userid', $sql, []);

        // Admins who authored a template appear via usermodified; skip the
        // 0 placeholder used when no author is recorded.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_certtemplates} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Admins who authored a fee structure appear via usermodified too.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_feestructures} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Admins who authored an adjustment rule appear via usermodified too.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_adjustrules} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Admins who applied an adjustment to a student's charge appear via
        // usermodified too; the automated late-fee task records 0, which is skipped.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_adjustments} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Applicants appear by userid; reviewers who acted on someone else's
        // application appear via usermodified (the 0 placeholder is skipped).
        $sql = "SELECT userid FROM {local_educheckoutsms_core_applications}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_applications} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Admins who set a course's admissions capacity appear via usermodified.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_admissioncaps} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // A guardian link names both parties, plus the admin who created it.
        $sql = "SELECT guardianid FROM {local_educheckoutsms_core_guardians}";
        $userlist->add_from_sql('guardianid', $sql, []);

        $sql = "SELECT learnerid FROM {local_educheckoutsms_core_guardians}";
        $userlist->add_from_sql('learnerid', $sql, []);

        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_guardians} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // A guardian arrears alert names the guardian notified and the learner
        // in arrears.
        $sql = "SELECT guardianid FROM {local_educheckoutsms_core_guardianalerts}";
        $userlist->add_from_sql('guardianid', $sql, []);

        $sql = "SELECT learnerid FROM {local_educheckoutsms_core_guardianalerts}";
        $userlist->add_from_sql('learnerid', $sql, []);

        // Admins who created or last changed a bookable resource.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_resources} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Admins who created or last changed a scheduled session.
        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_sessions} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Learners appear by userid on their attendance marks; whoever took a
        // mark appears via usermodified (the 0 placeholder is skipped).
        $sql = "SELECT userid FROM {local_educheckoutsms_core_attendance}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_attendance} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // An absence alert names the guardian notified and the absent learner.
        $sql = "SELECT guardianid FROM {local_educheckoutsms_core_absencealerts}";
        $userlist->add_from_sql('guardianid', $sql, []);

        $sql = "SELECT learnerid FROM {local_educheckoutsms_core_absencealerts}";
        $userlist->add_from_sql('learnerid', $sql, []);

        // Learners appear by userid on their welfare profile; whoever created or
        // last edited a profile appears via usermodified (0 placeholder skipped).
        $sql = "SELECT userid FROM {local_educheckoutsms_core_welfare}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_welfare} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);

        // Learners appear by userid on their vault documents; whoever uploaded a
        // document appears via usermodified (0 placeholder skipped).
        $sql = "SELECT userid FROM {local_educheckoutsms_core_documents}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT usermodified FROM {local_educheckoutsms_core_documents} WHERE usermodified <> 0";
        $userlist->add_from_sql('usermodified', $sql, []);
    }

    // Data export.

    /**
     * Export personal data for the given approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!($context instanceof \context_system)) {
                continue;
            }

            // phpcs:disable MoodleAudit.Performance.QueryInLoop.P1 -- Bounded: one system context, so this loop runs once.
            // Export extended user record.
            $records = $DB->get_records('local_educheckoutsms_core_users', ['userid' => $userid]);
            if ($records) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'User identity'],
                    (object) ['records' => array_values($records)]
                );
            }

            // Export payment records.
            $payments = $DB->get_records('local_educheckoutsms_core_payments', ['userid' => $userid]);
            if ($payments) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Payments'],
                    (object) ['records' => array_values($payments)]
                );
            }

            // Export tax invoices and their generated documents.
            $invoices = $DB->get_records('local_educheckoutsms_core_invoices', ['userid' => $userid]);
            if ($invoices) {
                $invoicesubcontext = [get_string('pluginname', 'local_educheckoutsms_core'), 'Invoices'];
                writer::with_context($context)->export_data(
                    $invoicesubcontext,
                    (object) ['records' => array_values($invoices)]
                );
                foreach ($invoices as $invoice) {
                    writer::with_context($context)->export_area_files(
                        $invoicesubcontext,
                        'local_educheckoutsms_core',
                        \local_educheckoutsms_core\invoice\manager::FILEAREA,
                        $invoice->id
                    );
                }
            }

            // Export fee charges and the payment allocations recorded against them.
            $charges = $DB->get_records('local_educheckoutsms_core_charges', ['userid' => $userid]);
            if ($charges) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Fee charges'],
                    (object) ['records' => array_values($charges)]
                );

                $allocations = $DB->get_records_sql(
                    'SELECT a.*
                       FROM {local_educheckoutsms_core_allocations} a
                      WHERE a.chargeid IN (
                                SELECT id FROM {local_educheckoutsms_core_charges} WHERE userid = :userid)',
                    ['userid' => $userid]
                );
                if ($allocations) {
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'local_educheckoutsms_core'), 'Fee payment allocations'],
                        (object) ['records' => array_values($allocations)]
                    );
                }

                $adjustments = $DB->get_records_sql(
                    'SELECT a.*
                       FROM {local_educheckoutsms_core_adjustments} a
                      WHERE a.chargeid IN (
                                SELECT id FROM {local_educheckoutsms_core_charges} WHERE userid = :userid)',
                    ['userid' => $userid]
                );
                if ($adjustments) {
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'local_educheckoutsms_core'), 'Account adjustments'],
                        (object) ['records' => array_values($adjustments)]
                    );
                }
            }

            // Export certificate records and their issued documents.
            $certs = $DB->get_records('local_educheckoutsms_core_certificates', ['userid' => $userid]);
            if ($certs) {
                $certsubcontext = [get_string('pluginname', 'local_educheckoutsms_core'), 'Certificates'];
                writer::with_context($context)->export_data(
                    $certsubcontext,
                    (object) ['records' => array_values($certs)]
                );
                foreach ($certs as $cert) {
                    writer::with_context($context)->export_area_files(
                        $certsubcontext,
                        'local_educheckoutsms_core',
                        \local_educheckoutsms_core\certificate\manager::FILEAREA,
                        $cert->id
                    );
                }
            }

            // Export any certificate templates this user authored. The content
            // is site configuration; the user's link to it is the usermodified.
            $templates = $DB->get_records(
                'local_educheckoutsms_core_certtemplates',
                ['usermodified' => $userid]
            );
            if ($templates) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Certificate templates'],
                    (object) ['records' => array_values($templates)]
                );
            }

            // Export any fee structures this user authored. Like templates, the
            // rule itself is site configuration; the user's link is usermodified.
            $structures = $DB->get_records(
                'local_educheckoutsms_core_feestructures',
                ['usermodified' => $userid]
            );
            if ($structures) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Fee structures'],
                    (object) ['records' => array_values($structures)]
                );
            }

            // Export any bookable resources this user authored. The resource is
            // site configuration; the user's link is usermodified.
            $resources = $DB->get_records(
                'local_educheckoutsms_core_resources',
                ['usermodified' => $userid]
            );
            if ($resources) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Timetabling resources'],
                    (object) ['records' => array_values($resources)]
                );
            }

            // Export any scheduled sessions this user authored. The session is
            // timetable configuration; the user's link is usermodified.
            $sessions = $DB->get_records(
                'local_educheckoutsms_core_sessions',
                ['usermodified' => $userid]
            );
            if ($sessions) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Scheduled sessions'],
                    (object) ['records' => array_values($sessions)]
                );
            }

            // Export any adjustment rules this user authored. Like the fee
            // structures, the rule is site configuration; the link is usermodified.
            $adjustrules = $DB->get_records(
                'local_educheckoutsms_core_adjustrules',
                ['usermodified' => $userid]
            );
            if ($adjustrules) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Adjustment rules'],
                    (object) ['records' => array_values($adjustrules)]
                );
            }

            // Export any adjustments this user applied to a student's charge.
            $appliedadjustments = $DB->get_records(
                'local_educheckoutsms_core_adjustments',
                ['usermodified' => $userid]
            );
            if ($appliedadjustments) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Adjustments applied'],
                    (object) ['records' => array_values($appliedadjustments)]
                );
            }

            // Export this learner's own course applications and any supporting
            // documents they uploaded with them.
            $applications = $DB->get_records(
                'local_educheckoutsms_core_applications',
                ['userid' => $userid]
            );
            if ($applications) {
                $applicationsubcontext = [get_string('pluginname', 'local_educheckoutsms_core'), 'Course applications'];
                writer::with_context($context)->export_data(
                    $applicationsubcontext,
                    (object) ['records' => array_values($applications)]
                );
                foreach ($applications as $application) {
                    writer::with_context($context)->export_area_files(
                        $applicationsubcontext,
                        'local_educheckoutsms_core',
                        \local_educheckoutsms_core\admission\application_manager::FILEAREA,
                        $application->id
                    );
                }
            }

            // Export the reviewer's audit trail for applications they changed on
            // another learner's behalf (their own are covered above via userid).
            // Only the reviewer's own audit fields are exported: the applicant's
            // identity, course choice, and supporting statement are that
            // learner's personal data, not the reviewer's, so a reviewer's export
            // must never leak another applicant's admissions statement.
            $reviewedapplications = $DB->get_records(
                'local_educheckoutsms_core_applications',
                ['usermodified' => $userid]
            );
            if ($reviewedapplications) {
                $auditrecords = array_map(static function ($application) {
                    return (object) [
                        'applicationid' => $application->id,
                        'status'        => $application->status,
                        'timemodified'  => $application->timemodified,
                    ];
                }, array_values($reviewedapplications));
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Applications reviewed'],
                    (object) ['records' => $auditrecords]
                );
            }

            // Export any course capacities this user set. Like the fee
            // structures, the capacity is site configuration; the link is
            // usermodified.
            $capacities = $DB->get_records(
                'local_educheckoutsms_core_admissioncaps',
                ['usermodified' => $userid]
            );
            if ($capacities) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Admissions capacities'],
                    (object) ['records' => array_values($capacities)]
                );
            }

            // Export the full guardian links this user is a party to — either the
            // guardian or the followed learner. These are the user's own
            // relationship data.
            $guardianlinks = $DB->get_records_sql(
                'SELECT g.*
                   FROM {local_educheckoutsms_core_guardians} g
                  WHERE g.guardianid = :guardianid
                     OR g.learnerid = :learnerid',
                ['guardianid' => $userid, 'learnerid' => $userid]
            );
            if ($guardianlinks) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Guardian links'],
                    (object) ['records' => array_values($guardianlinks)]
                );
            }

            // Export the audit trail for links this user created between two other
            // users. Only the actor's own fields are exported: the other users'
            // identities (guardianid/learnerid) are their personal data, not this
            // admin's, so an actor-only export must not disclose the relationship.
            $createdlinks = $DB->get_records_sql(
                'SELECT g.*
                   FROM {local_educheckoutsms_core_guardians} g
                  WHERE g.usermodified = :usermodified
                    AND g.guardianid <> :guardianid
                    AND g.learnerid <> :learnerid',
                ['usermodified' => $userid, 'guardianid' => $userid, 'learnerid' => $userid]
            );
            if ($createdlinks) {
                $auditlinks = array_map(static function ($link) {
                    return (object) [
                        'linkid'       => $link->id,
                        'relationship' => $link->relationship,
                        'timemodified' => $link->timemodified,
                    ];
                }, array_values($createdlinks));
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Guardian links created'],
                    (object) ['records' => $auditlinks]
                );
            }

            // Export the arrears alerts this user is a party to — either the
            // guardian who was notified or the learner the alert was about. Both
            // are principals of the alert, so each sees the full row.
            $arrearsalerts = $DB->get_records_sql(
                'SELECT a.*
                   FROM {local_educheckoutsms_core_guardianalerts} a
                  WHERE a.guardianid = :guardianid
                     OR a.learnerid = :learnerid',
                ['guardianid' => $userid, 'learnerid' => $userid]
            );
            if ($arrearsalerts) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Guardian arrears alerts'],
                    (object) ['records' => array_values($arrearsalerts)]
                );
            }

            // Export this learner's own attendance marks.
            $attendance = $DB->get_records(
                'local_educheckoutsms_core_attendance',
                ['userid' => $userid]
            );
            if ($attendance) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Attendance'],
                    (object) ['records' => array_values($attendance)]
                );
            }

            // Export the audit trail for marks this user took on other learners
            // (their own attendance is covered above via userid). Only the
            // marker's own audit fields are exported: another learner's identity
            // and attendance status are that learner's personal data, so a
            // marker's export must not disclose who else was present or absent.
            $markstaken = $DB->get_records_select(
                'local_educheckoutsms_core_attendance',
                'usermodified = :usermodified AND userid <> :userid',
                ['usermodified' => $userid, 'userid' => $userid]
            );
            if ($markstaken) {
                $markaudit = array_map(static function ($mark) {
                    return (object) [
                        'markid'       => $mark->id,
                        'sessionid'    => $mark->sessionid,
                        'timemodified' => $mark->timemodified,
                    ];
                }, array_values($markstaken));
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Attendance marks taken'],
                    (object) ['records' => $markaudit]
                );
            }

            // Export the absence alerts this user is a party to — either the
            // guardian who was notified or the learner the alert was about. Both
            // are principals of the alert, so each sees the full row.
            $absencealerts = $DB->get_records_sql(
                'SELECT a.*
                   FROM {local_educheckoutsms_core_absencealerts} a
                  WHERE a.guardianid = :guardianid
                     OR a.learnerid = :learnerid',
                ['guardianid' => $userid, 'learnerid' => $userid]
            );
            if ($absencealerts) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Attendance absence alerts'],
                    (object) ['records' => array_values($absencealerts)]
                );
            }

            // Export this learner's own welfare profile.
            $welfare = $DB->get_records('local_educheckoutsms_core_welfare', ['userid' => $userid]);
            if ($welfare) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Welfare'],
                    (object) ['records' => array_values($welfare)]
                );
            }

            // Export the audit trail for welfare profiles this user edited for
            // other learners (their own profile is covered above via userid).
            // Only the editor's own audit fields are exported: another learner's
            // medical and contact details are that learner's personal data, so an
            // editor's export must not disclose them.
            $welfareedited = $DB->get_records_select(
                'local_educheckoutsms_core_welfare',
                'usermodified = :usermodified AND userid <> :userid',
                ['usermodified' => $userid, 'userid' => $userid]
            );
            if ($welfareedited) {
                $welfareaudit = array_map(static function ($profile) {
                    return (object) [
                        'welfareid'    => $profile->id,
                        'timemodified' => $profile->timemodified,
                    ];
                }, array_values($welfareedited));
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Welfare profiles edited'],
                    (object) ['records' => $welfareaudit]
                );
            }

            // Export this learner's own vault documents and their stored files.
            $documents = $DB->get_records('local_educheckoutsms_core_documents', ['userid' => $userid]);
            if ($documents) {
                $documentsubcontext = [get_string('pluginname', 'local_educheckoutsms_core'), 'Documents'];
                writer::with_context($context)->export_data(
                    $documentsubcontext,
                    (object) ['records' => array_values($documents)]
                );
                foreach ($documents as $document) {
                    writer::with_context($context)->export_area_files(
                        $documentsubcontext,
                        'local_educheckoutsms_core',
                        \local_educheckoutsms_core\welfare\document_manager::FILEAREA,
                        $document->id
                    );
                }
            }

            // Export the audit trail for documents this user uploaded for other
            // learners (their own documents are covered above via userid). Only
            // the uploader's own audit fields are exported — not the file name or
            // the owning learner — since another learner's document is that
            // learner's personal data.
            $documentsuploaded = $DB->get_records_select(
                'local_educheckoutsms_core_documents',
                'usermodified = :usermodified AND userid <> :userid',
                ['usermodified' => $userid, 'userid' => $userid]
            );
            if ($documentsuploaded) {
                $documentaudit = array_map(static function ($document) {
                    return (object) [
                        'documentid'  => $document->id,
                        'timecreated' => $document->timecreated,
                    ];
                }, array_values($documentsuploaded));
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckoutsms_core'), 'Documents uploaded'],
                    (object) ['records' => $documentaudit]
                );
            }
            // phpcs:enable MoodleAudit.Performance.QueryInLoop.P1
        }
    }

    // Data deletion.

    /**
     * Delete all personal data for all users in the given context.
     *
     * @param \context $context The context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if (!($context instanceof \context_system)) {
            return;
        }

        // Remove the issued certificate documents before their rows.
        self::delete_certificate_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_certificates', 'id', '')
        );

        // Invoices hold personal financial data and reference payments, so
        // their documents and rows go before the payment rows.
        self::delete_invoice_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_invoices', 'id', '')
        );

        // Remove every application's supporting documents before their rows.
        self::delete_application_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_applications', 'id', '')
        );

        // Remove every vault document's stored file before its metadata row.
        self::delete_document_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_documents', 'id', '')
        );

        // Security-lint: ignore S12 (GDPR erasure path; the privacy subsystem audits erasure, not per-table events).
        $DB->delete_records('local_educheckoutsms_core_users');
        // Absence alerts reference attendance marks, so they go before the
        // marks. Both are per-learner data with no further dependants.
        $DB->delete_records('local_educheckoutsms_core_absencealerts');
        $DB->delete_records('local_educheckoutsms_core_attendance');
        // Invoice, allocation, adjustment, and webhook-event rows reference
        // payments or charges, so they go before those tables.
        $DB->delete_records('local_educheckoutsms_core_invoices');
        $DB->delete_records('local_educheckoutsms_core_allocations');
        $DB->delete_records('local_educheckoutsms_core_adjustments');
        // Arrears alerts reference charges, so they go before the charge rows.
        $DB->delete_records('local_educheckoutsms_core_guardianalerts');
        $DB->delete_records('local_educheckoutsms_core_charges');
        $DB->delete_records('local_educheckoutsms_core_stripe_events');
        $DB->delete_records('local_educheckoutsms_core_payments');
        $DB->delete_records('local_educheckoutsms_core_certificates');
        $DB->delete_records('local_educheckoutsms_core_enrolments');
        $DB->delete_records('local_educheckoutsms_core_applications');
        $DB->delete_records('local_educheckoutsms_core_guardians');
        // Welfare profiles are per-learner rows with no dependants.
        $DB->delete_records('local_educheckoutsms_core_welfare');
        // Vault document files were removed above; drop their metadata rows.
        $DB->delete_records('local_educheckoutsms_core_documents');

        // Templates and fee structures are shared configuration, not per-user
        // rows; anonymise the authoring reference rather than deleting them.
        $DB->set_field_select(
            'local_educheckoutsms_core_certtemplates',
            'usermodified',
            0,
            'usermodified <> ?',
            [0]
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_feestructures',
            'usermodified',
            0,
            'usermodified <> ?',
            [0]
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_adjustrules',
            'usermodified',
            0,
            'usermodified <> ?',
            [0]
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_admissioncaps',
            'usermodified',
            0,
            'usermodified <> ?',
            [0]
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_resources',
            'usermodified',
            0,
            'usermodified <> ?',
            [0]
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_sessions',
            'usermodified',
            0,
            'usermodified <> ?',
            [0]
        );
    }

    /**
     * Delete personal data for the given approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!($context instanceof \context_system)) {
                continue;
            }

            // phpcs:disable MoodleAudit.Performance.QueryInLoop.P1 -- Bounded: one system context, so this loop runs once.
            // Remove the issued certificate documents before their rows.
            self::delete_certificate_files(
                $DB->get_fieldset_select(
                    'local_educheckoutsms_core_certificates',
                    'id',
                    'userid = :userid',
                    ['userid' => $userid]
                )
            );

            // Remove this user's invoice documents before their rows.
            self::delete_invoice_files(
                $DB->get_fieldset_select(
                    'local_educheckoutsms_core_invoices',
                    'id',
                    'userid = :userid',
                    ['userid' => $userid]
                )
            );

            // Remove this applicant's supporting documents before their rows.
            self::delete_application_files(
                $DB->get_fieldset_select(
                    'local_educheckoutsms_core_applications',
                    'id',
                    'userid = :userid',
                    ['userid' => $userid]
                )
            );

            // Remove this learner's vault document files before their rows.
            self::delete_document_files(
                $DB->get_fieldset_select(
                    'local_educheckoutsms_core_documents',
                    'id',
                    'userid = :userid',
                    ['userid' => $userid]
                )
            );

            // Security-lint: ignore S12 (GDPR erasure path; the privacy subsystem audits erasure, not per-table events).
            $DB->delete_records('local_educheckoutsms_core_users', ['userid' => $userid]);
            // Absence alerts naming this user as either party — the notified
            // guardian or the absent learner — go before the attendance marks
            // they reference (an alert about this learner points at a mark of
            // theirs, deleted next).
            $DB->delete_records_select(
                'local_educheckoutsms_core_absencealerts',
                'guardianid = :guardianid OR learnerid = :learnerid',
                ['guardianid' => $userid, 'learnerid' => $userid]
            );
            // This learner's own attendance marks go; this user's authorship of
            // another learner's marks is anonymised below, not deleted.
            $DB->delete_records('local_educheckoutsms_core_attendance', ['userid' => $userid]);
            // This learner's own welfare profile goes; this user's authorship of
            // another learner's profile is anonymised below, not deleted.
            $DB->delete_records('local_educheckoutsms_core_welfare', ['userid' => $userid]);
            // This learner's own vault documents go (files removed above); this
            // user's uploads for other learners are anonymised below, not deleted.
            $DB->delete_records('local_educheckoutsms_core_documents', ['userid' => $userid]);
            // Invoice, allocation, and webhook-event rows reference payments (and
            // allocations reference charges), so they go before those tables.
            $DB->delete_records('local_educheckoutsms_core_invoices', ['userid' => $userid]);
            $DB->delete_records_select(
                'local_educheckoutsms_core_allocations',
                'chargeid IN (SELECT id FROM {local_educheckoutsms_core_charges} WHERE userid = :userid)',
                ['userid' => $userid]
            );
            $DB->delete_records_select(
                'local_educheckoutsms_core_adjustments',
                'chargeid IN (SELECT id FROM {local_educheckoutsms_core_charges} WHERE userid = :userid)',
                ['userid' => $userid]
            );
            // Arrears alerts naming this user as either party — the notified
            // guardian or the learner in arrears — go before the charge rows,
            // since an alert references a charge.
            $DB->delete_records_select(
                'local_educheckoutsms_core_guardianalerts',
                'guardianid = :guardianid OR learnerid = :learnerid',
                ['guardianid' => $userid, 'learnerid' => $userid]
            );
            $DB->delete_records('local_educheckoutsms_core_charges', ['userid' => $userid]);
            // Anonymise this admin's authorship of any other student's charge.
            $DB->set_field(
                'local_educheckoutsms_core_charges',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            $DB->delete_records_select(
                'local_educheckoutsms_core_stripe_events',
                'paymentid IN (SELECT id FROM {local_educheckoutsms_core_payments} WHERE userid = :userid)',
                ['userid' => $userid]
            );
            $DB->delete_records('local_educheckoutsms_core_payments', ['userid' => $userid]);
            $DB->delete_records('local_educheckoutsms_core_certificates', ['userid' => $userid]);
            $DB->delete_records('local_educheckoutsms_core_enrolments', ['userid' => $userid]);
            // The learner's own applications go; a reviewer's authorship of any
            // other student's application is anonymised below, not deleted.
            $DB->delete_records('local_educheckoutsms_core_applications', ['userid' => $userid]);
            // A guardian link is personal data for both parties, so a link where
            // the user is the guardian or the followed learner is removed; a link
            // between two other users that this user merely created is anonymised
            // below.
            $DB->delete_records_select(
                'local_educheckoutsms_core_guardians',
                'guardianid = :guardianid OR learnerid = :learnerid',
                ['guardianid' => $userid, 'learnerid' => $userid]
            );

            // Anonymise this admin's authorship of any shared template or
            // fee structure.
            $DB->set_field(
                'local_educheckoutsms_core_certtemplates',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            $DB->set_field(
                'local_educheckoutsms_core_feestructures',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            $DB->set_field(
                'local_educheckoutsms_core_adjustrules',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this admin's authorship of an adjustment applied to
            // another student's charge (their own charges' adjustments are gone).
            $DB->set_field(
                'local_educheckoutsms_core_adjustments',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this reviewer's authorship of any other student's
            // application (their own applications are already deleted above).
            $DB->set_field(
                'local_educheckoutsms_core_applications',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this admin's authorship of any course capacity.
            $DB->set_field(
                'local_educheckoutsms_core_admissioncaps',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this admin's authorship of a guardian link between two
            // other users (links naming this user as a party are deleted above).
            $DB->set_field(
                'local_educheckoutsms_core_guardians',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this admin's authorship of any bookable resource.
            $DB->set_field(
                'local_educheckoutsms_core_resources',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this admin's authorship of any scheduled session.
            $DB->set_field(
                'local_educheckoutsms_core_sessions',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this user's authorship of another learner's attendance
            // mark (their own marks are already deleted above).
            $DB->set_field(
                'local_educheckoutsms_core_attendance',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this user's authorship of another learner's welfare
            // profile (their own profile is already deleted above).
            $DB->set_field(
                'local_educheckoutsms_core_welfare',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // Anonymise this user's upload of another learner's vault document
            // (their own documents are already deleted above).
            $DB->set_field(
                'local_educheckoutsms_core_documents',
                'usermodified',
                0,
                ['usermodified' => $userid]
            );
            // phpcs:enable MoodleAudit.Performance.QueryInLoop.P1
        }
    }

    /**
     * Delete personal data for the given approved userlist.
     *
     * @param approved_userlist $userlist The approved userlist.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();

        if (!($context instanceof \context_system)) {
            return;
        }

        $userids = $userlist->get_userids();

        if (empty($userids)) {
            return;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        // Remove the issued certificate documents before their rows.
        self::delete_certificate_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_certificates', 'id', "userid $insql", $inparams)
        );

        // Remove these users' invoice documents before their rows.
        self::delete_invoice_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_invoices', 'id', "userid $insql", $inparams)
        );

        // Remove these applicants' supporting documents before their rows.
        self::delete_application_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_applications', 'id', "userid $insql", $inparams)
        );

        // Remove these learners' vault document files before their rows.
        self::delete_document_files(
            $DB->get_fieldset_select('local_educheckoutsms_core_documents', 'id', "userid $insql", $inparams)
        );

        // Security-lint: ignore S12 (GDPR erasure path; the privacy subsystem audits erasure, not per-table events).
        $DB->delete_records_select('local_educheckoutsms_core_users', "userid $insql", $inparams);
        // Absence alerts naming any of these users as a party go before the
        // attendance marks they reference. Distinct parameter sets so the two IN
        // clauses do not collide.
        [$abgsql, $abgparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'abgpn');
        [$ablsql, $ablparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'ablpn');
        $DB->delete_records_select(
            'local_educheckoutsms_core_absencealerts',
            "guardianid $abgsql OR learnerid $ablsql",
            array_merge($abgparams, $ablparams)
        );
        // These learners' own attendance marks go; their authorship of another
        // learner's marks is anonymised below, not deleted.
        $DB->delete_records_select('local_educheckoutsms_core_attendance', "userid $insql", $inparams);
        // These learners' own welfare profiles go; their authorship of another
        // learner's profile is anonymised below, not deleted.
        $DB->delete_records_select('local_educheckoutsms_core_welfare', "userid $insql", $inparams);
        // These learners' own vault documents go (files removed above); their
        // uploads for other learners are anonymised below, not deleted.
        $DB->delete_records_select('local_educheckoutsms_core_documents', "userid $insql", $inparams);
        // Invoice, allocation, and webhook-event rows reference payments (and
        // allocations reference charges), so they go before those tables.
        $DB->delete_records_select('local_educheckoutsms_core_invoices', "userid $insql", $inparams);
        $DB->delete_records_select(
            'local_educheckoutsms_core_allocations',
            "chargeid IN (SELECT id FROM {local_educheckoutsms_core_charges} WHERE userid $insql)",
            $inparams
        );
        $DB->delete_records_select(
            'local_educheckoutsms_core_adjustments',
            "chargeid IN (SELECT id FROM {local_educheckoutsms_core_charges} WHERE userid $insql)",
            $inparams
        );
        // Arrears alerts naming any of these users as a party go before the
        // charge rows, since an alert references a charge. Distinct parameter
        // sets so the two IN clauses do not collide.
        [$gasql, $gaparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'gapn');
        [$lasql, $laparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'lapn');
        $DB->delete_records_select(
            'local_educheckoutsms_core_guardianalerts',
            "guardianid $gasql OR learnerid $lasql",
            array_merge($gaparams, $laparams)
        );
        $DB->delete_records_select('local_educheckoutsms_core_charges', "userid $insql", $inparams);
        // Anonymise these admins' authorship of any other student's charge.
        $DB->set_field_select(
            'local_educheckoutsms_core_charges',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->delete_records_select(
            'local_educheckoutsms_core_stripe_events',
            "paymentid IN (SELECT id FROM {local_educheckoutsms_core_payments} WHERE userid $insql)",
            $inparams
        );
        $DB->delete_records_select('local_educheckoutsms_core_payments', "userid $insql", $inparams);
        $DB->delete_records_select('local_educheckoutsms_core_certificates', "userid $insql", $inparams);
        $DB->delete_records_select('local_educheckoutsms_core_enrolments', "userid $insql", $inparams);
        // The applicants' own applications go; a reviewer's authorship of any
        // other student's application is anonymised below, not deleted.
        $DB->delete_records_select('local_educheckoutsms_core_applications', "userid $insql", $inparams);
        // Guardian links naming any of these users as a party are removed; links
        // they merely created between other users are anonymised below. Distinct
        // parameter sets so the two IN clauses do not reuse the same placeholders.
        [$gsql, $gparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'gpn');
        [$lsql, $lparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'lpn');
        $DB->delete_records_select(
            'local_educheckoutsms_core_guardians',
            "guardianid $gsql OR learnerid $lsql",
            array_merge($gparams, $lparams)
        );

        // Anonymise these admins' authorship of any shared template or
        // fee structure.
        $DB->set_field_select(
            'local_educheckoutsms_core_certtemplates',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_feestructures',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_adjustrules',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_adjustments',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_applications',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_admissioncaps',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_resources',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_sessions',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        $DB->set_field_select(
            'local_educheckoutsms_core_guardians',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        // Anonymise these users' authorship of another learner's attendance
        // marks (their own marks are already deleted above).
        $DB->set_field_select(
            'local_educheckoutsms_core_attendance',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        // Anonymise these users' authorship of another learner's welfare profile
        // (their own profiles are already deleted above).
        $DB->set_field_select(
            'local_educheckoutsms_core_welfare',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
        // Anonymise these users' upload of another learner's vault document
        // (their own documents are already deleted above).
        $DB->set_field_select(
            'local_educheckoutsms_core_documents',
            'usermodified',
            0,
            "usermodified $insql",
            $inparams
        );
    }

    /**
     * Deletes the stored documents for the given certificate ids.
     *
     * Certificate PDFs hold personal data (holder name and course), so they
     * must be removed alongside the certificate rows during a privacy erasure.
     *
     * @param  array $certids Certificate record ids whose files to remove.
     * @return void
     */
    protected static function delete_certificate_files(array $certids): void {
        if (empty($certids)) {
            return;
        }

        $fs = get_file_storage();
        $systemcontextid = \context_system::instance()->id;

        foreach ($certids as $certid) {
            $fs->delete_area_files(
                $systemcontextid,
                'local_educheckoutsms_core',
                \local_educheckoutsms_core\certificate\manager::FILEAREA,
                (int) $certid
            );
        }
    }

    /**
     * Deletes the stored documents for the given invoice ids.
     *
     * Invoice PDFs hold personal data (the buyer's name and email), so they
     * must be removed alongside the invoice rows during a privacy erasure.
     *
     * @param  array $invoiceids Invoice record ids whose files to remove.
     * @return void
     */
    protected static function delete_invoice_files(array $invoiceids): void {
        if (empty($invoiceids)) {
            return;
        }

        $fs = get_file_storage();
        $systemcontextid = \context_system::instance()->id;

        foreach ($invoiceids as $invoiceid) {
            $fs->delete_area_files(
                $systemcontextid,
                'local_educheckoutsms_core',
                \local_educheckoutsms_core\invoice\manager::FILEAREA,
                (int) $invoiceid
            );
        }
    }

    /**
     * Deletes the stored documents for the given application ids.
     *
     * Supporting documents on an application are the applicant's personal data,
     * so they must be removed alongside the application rows during an erasure.
     *
     * @param  array $applicationids Application record ids whose files to remove.
     * @return void
     */
    protected static function delete_application_files(array $applicationids): void {
        if (empty($applicationids)) {
            return;
        }

        $fs = get_file_storage();
        $systemcontextid = \context_system::instance()->id;

        foreach ($applicationids as $applicationid) {
            $fs->delete_area_files(
                $systemcontextid,
                'local_educheckoutsms_core',
                \local_educheckoutsms_core\admission\application_manager::FILEAREA,
                (int) $applicationid
            );
        }
    }

    /**
     * Deletes the stored files for the given vault document ids.
     *
     * A vault document's file is a learner's inbound record (an ID, a prior
     * transcript), so it must be removed alongside its metadata row during an
     * erasure.
     *
     * @param  array $documentids Document record ids whose files to remove.
     * @return void
     */
    protected static function delete_document_files(array $documentids): void {
        if (empty($documentids)) {
            return;
        }

        $fs = get_file_storage();
        $systemcontextid = \context_system::instance()->id;

        foreach ($documentids as $documentid) {
            $fs->delete_area_files(
                $systemcontextid,
                'local_educheckoutsms_core',
                \local_educheckoutsms_core\welfare\document_manager::FILEAREA,
                (int) $documentid
            );
        }
    }
}
