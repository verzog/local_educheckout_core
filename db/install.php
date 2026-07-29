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
 * Install-time predecessor migration for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

/**
 * Runs first-install steps for local_educheckoutsms_core.
 *
 * This plugin was rebranded from local_educheckout_core. Moodle treats the
 * renamed component as a brand-new plugin, so without a bridge it would create
 * an empty schema and orphan the predecessor's tables, settings, capability
 * grants, and stored files. When the predecessor is detected on disk-less
 * config, migrate its data across before the site continues.
 *
 * On a genuinely fresh install — including moodle-plugin-ci, where no
 * predecessor exists — this is a no-op and install.xml's schema is used as-is.
 *
 * @return bool True on success.
 */
function xmldb_local_educheckoutsms_core_install(): bool {
    return local_educheckoutsms_core_migrate_predecessor(
        'local_educheckout_core',
        'local_educheckoutsms_core'
    );
}

/**
 * Migrates every artefact recorded under an old component name to the new one.
 *
 * Covers the schema tables, plugin configuration, capability grants, stored
 * files, and queued adhoc tasks. The empty tables install.xml just created are
 * dropped and the populated predecessor tables are renamed into their place, so
 * no rows are copied and the schema stays identical to install.xml.
 *
 * @param  string $old The predecessor component (e.g. local_educheckout_core).
 * @param  string $new The current component (e.g. local_educheckoutsms_core).
 * @return bool        True on success.
 */
function local_educheckoutsms_core_migrate_predecessor(string $old, string $new): bool {
    global $DB;

    // A missing version marker means no predecessor: a fresh install (CI
    // included), so there is nothing to migrate.
    if (get_config($old, 'version') === false) {
        return true;
    }

    $dbman = $DB->get_manager();

    // Map every predecessor table to its new name. Drop the empty install.xml
    // tables first, then rename the populated ones in, so no two names collide
    // mid-migration.
    $renames = [];
    foreach ($DB->get_tables(false) as $tablename) {
        if (strpos($tablename, $old . '_') === 0) {
            $renames[$tablename] = $new . substr($tablename, strlen($old));
        }
    }
    foreach ($renames as $newname) {
        $newtable = new xmldb_table($newname);
        if ($dbman->table_exists($newtable)) {
            $dbman->drop_table($newtable);
        }
    }
    foreach ($renames as $oldname => $newname) {
        $dbman->rename_table(new xmldb_table($oldname), $newname);
    }

    // Carry plugin configuration across, without clobbering any value the new
    // install already set. The version marker is left to Moodle's installer.
    foreach ((array) get_config($old) as $name => $value) {
        if ($name === 'version') {
            continue;
        }
        if (get_config($new, $name) === false) {
            set_config($name, $value, $new);
        }
    }

    // Re-point capability grants from the old capability names to the new ones,
    // dropping any grant the fresh install already holds.
    $oldprefix = local_educheckoutsms_core_capability_prefix($old);
    $newprefix = local_educheckoutsms_core_capability_prefix($new);
    $grants = $DB->get_records_select(
        'role_capabilities',
        $DB->sql_like('capability', ':cap'),
        ['cap' => $DB->sql_like_escape($oldprefix) . '%']
    );
    foreach ($grants as $grant) {
        $renamed = $newprefix . substr($grant->capability, strlen($oldprefix));
        $duplicate = $DB->record_exists('role_capabilities', [
            'roleid' => $grant->roleid,
            'contextid' => $grant->contextid,
            'capability' => $renamed,
        ]);
        if ($duplicate) {
            $DB->delete_records('role_capabilities', ['id' => $grant->id]);
        } else {
            $DB->set_field('role_capabilities', 'capability', $renamed, ['id' => $grant->id]);
        }
    }

    // Re-home stored files so uploaded content keeps resolving under the new
    // component.
    $DB->set_field('files', 'component', $new, ['component' => $old]);

    // Re-point any queued adhoc tasks at the renamed classes so pending work
    // still runs after the rebrand.
    foreach ($DB->get_records('task_adhoc', ['component' => $old]) as $task) {
        $DB->update_record('task_adhoc', (object) [
            'id' => $task->id,
            'component' => $new,
            'classname' => str_replace('\\' . $old . '\\', '\\' . $new . '\\', $task->classname),
        ]);
    }

    return true;
}

/**
 * Builds the capability-name prefix for a local plugin component.
 *
 * @param  string $component The plugin component (e.g. local_educheckoutsms_core).
 * @return string            The capability prefix (e.g. local/educheckoutsms_core:).
 */
function local_educheckoutsms_core_capability_prefix(string $component): string {
    return preg_replace('/^local_/', 'local/', $component) . ':';
}
