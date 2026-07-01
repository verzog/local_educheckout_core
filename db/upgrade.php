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
 * Upgrade steps for the EduCheckout Platform core plugin.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

/**
 * Runs the upgrade steps for local_educheckout_core.
 *
 * @param  int  $oldversion The version number we are upgrading from.
 * @return bool             True on success.
 */
function xmldb_local_educheckout_core_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026062600) {
        // Make the enrolment pathway column nullable.
        // Enrolments that no licensed pathway claims are recorded with a NULL
        // pathway. The original NOT NULL constraint made those inserts throw,
        // and the observer swallowed the error, so the enrolment table stayed
        // empty on any site with no pathway licensed yet.
        $table = new xmldb_table('local_educheckout_core_enrolments');
        $field = new xmldb_field(
            'pathway',
            XMLDB_TYPE_CHAR,
            '64',
            null,
            null,
            null,
            null,
            'courseid'
        );

        if ($dbman->field_exists($table, $field)) {
            $dbman->change_field_notnull($table, $field);
        }

        // EduCheckout Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026062600, 'local', 'educheckout_core');
    }

    if ($oldversion < 2026062903) {
        // Add issue-time snapshot columns to the certificate log. The verifier
        // reports these frozen names so a later rename of the holder or course
        // cannot make it disagree with the immutable issued document. The columns
        // are nullable with no default: XMLDB rejects a CHAR NOT NULL column with
        // an empty-string default, and existing rows have no name to backfill.
        $table = new xmldb_table('local_educheckout_core_certificates');

        $holdername = new xmldb_field('holdername', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'code');
        if (!$dbman->field_exists($table, $holdername)) {
            $dbman->add_field($table, $holdername);
        }

        $coursename = new xmldb_field('coursename', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'holdername');
        if (!$dbman->field_exists($table, $coursename)) {
            $dbman->add_field($table, $coursename);
        }

        // EduCheckout Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026062903, 'local', 'educheckout_core');
    }

    return true;
}
