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

namespace local_educheckout_core\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API provider for EduCheckout Platform core.
 *
 * Implements the full Moodle Privacy API to comply with the
 * Australian Privacy Principles (APP) and GDPR.
 *
 * Tables in scope:
 *   - mdl_educheckout_core_users     (extended identity fields)
 *   - mdl_educheckout_core_enrolments (enrolment envelope records)
 *   - mdl_educheckout_core_payments   (Stripe transaction ledger)
 *   - mdl_educheckout_core_certificates (certificate issuance log)
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider
{

    // -----------------------------------------------------------------------
    // Metadata — describes what personal data this plugin stores.
    // -----------------------------------------------------------------------

    /**
     * Returns metadata describing the personal data stored by this plugin.
     *
     * @param  collection $collection The metadata collection to populate.
     * @return collection             The populated collection.
     */
    public static function get_metadata(collection $collection) : collection
    {
        $collection->add_database_table(
            'educheckout_core_users',
            [
                'userid'       => 'privacy:metadata:educheckout_core_users:userid',
                'timecreated'  => 'privacy:metadata:educheckout_core_users:created',
                'timemodified' => 'privacy:metadata:educheckout_core_users:modified',
            ],
            'privacy:metadata:educheckout_core_users'
        );

        $collection->add_database_table(
            'educheckout_core_payments',
            [
                'userid'      => 'privacy:metadata:educheckout_core_payments:userid',
                'amount'      => 'privacy:metadata:educheckout_core_payments:amount',
                'timecreated' => 'privacy:metadata:educheckout_core_payments:timecreated',
            ],
            'privacy:metadata:educheckout_core_payments'
        );

        return $collection;
    }

    // -----------------------------------------------------------------------
    // Context discovery — find contexts that contain data for a given user.
    // -----------------------------------------------------------------------

    /**
     * Get the list of contexts that contain personal data for the given user.
     *
     * EduCheckout Platform stores all data at CONTEXT_SYSTEM level.
     *
     * @param  int         $userid The Moodle user ID.
     * @return contextlist         The list of contexts.
     */
    public static function get_contexts_for_userid(int $userid) : contextlist
    {
        $contextlist = new contextlist();

        // All EduCheckout core data lives in the system context.
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                 WHERE ctx.contextlevel = :contextlevel
                   AND EXISTS (
                       SELECT 1 FROM {educheckout_core_users} ecu
                        WHERE ecu.userid = :userid
                   )";

        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_SYSTEM,
            'userid'       => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a given context.
     *
     * @param userlist $userlist The userlist to populate.
     */
    public static function get_users_in_context(userlist $userlist) : void
    {
        $context = $userlist->get_context();

        if (!($context instanceof \context_system)) {
            return;
        }

        $sql = "SELECT userid FROM {educheckout_core_users}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT userid FROM {educheckout_core_payments}";
        $userlist->add_from_sql('userid', $sql, []);

        $sql = "SELECT userid FROM {educheckout_core_certificates}";
        $userlist->add_from_sql('userid', $sql, []);
    }

    // -----------------------------------------------------------------------
    // Data export
    // -----------------------------------------------------------------------

    /**
     * Export personal data for the given approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export.
     */
    public static function export_user_data(approved_contextlist $contextlist) : void
    {
        global $DB;

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!($context instanceof \context_system)) {
                continue;
            }

            // Export extended user record.
            $records = $DB->get_records('educheckout_core_users', ['userid' => $userid]);
            if ($records) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckout_core'), 'User identity'],
                    (object) ['records' => array_values($records)]
                );
            }

            // Export payment records.
            $payments = $DB->get_records('educheckout_core_payments', ['userid' => $userid]);
            if ($payments) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckout_core'), 'Payments'],
                    (object) ['records' => array_values($payments)]
                );
            }

            // Export certificate records.
            $certs = $DB->get_records('educheckout_core_certificates', ['userid' => $userid]);
            if ($certs) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_educheckout_core'), 'Certificates'],
                    (object) ['records' => array_values($certs)]
                );
            }
        }
    }

    // -----------------------------------------------------------------------
    // Data deletion
    // -----------------------------------------------------------------------

    /**
     * Delete all personal data for all users in the given context.
     *
     * @param \context $context The context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context) : void
    {
        global $DB;

        if (!($context instanceof \context_system)) {
            return;
        }

        $DB->delete_records('educheckout_core_users');
        $DB->delete_records('educheckout_core_payments');
        $DB->delete_records('educheckout_core_certificates');
        $DB->delete_records('educheckout_core_enrolments');
    }

    /**
     * Delete personal data for the given approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) : void
    {
        global $DB;

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!($context instanceof \context_system)) {
                continue;
            }

            $DB->delete_records('educheckout_core_users',       ['userid' => $userid]);
            $DB->delete_records('educheckout_core_payments',    ['userid' => $userid]);
            $DB->delete_records('educheckout_core_certificates',['userid' => $userid]);
            $DB->delete_records('educheckout_core_enrolments',  ['userid' => $userid]);
        }
    }

    /**
     * Delete personal data for the given approved userlist.
     *
     * @param approved_userlist $userlist The approved userlist.
     */
    public static function delete_data_for_users(approved_userlist $userlist) : void
    {
        global $DB;

        $context = $userlist->get_context();

        if (!($context instanceof \context_system)) {
            return;
        }

        $userids = $userlist->get_userids();

        if (empty($userids)) {
            return;
        }

        list($insql, $inparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        $DB->delete_records_select('educheckout_core_users',        "userid $insql", $inparams);
        $DB->delete_records_select('educheckout_core_payments',     "userid $insql", $inparams);
        $DB->delete_records_select('educheckout_core_certificates', "userid $insql", $inparams);
        $DB->delete_records_select('educheckout_core_enrolments',   "userid $insql", $inparams);
    }
}
