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
 * Upgrade steps for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

/**
 * Runs the upgrade steps for local_educheckoutsms_core.
 *
 * @param  int  $oldversion The version number we are upgrading from.
 * @return bool             True on success.
 */
function xmldb_local_educheckoutsms_core_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026062600) {
        // Make the enrolment pathway column nullable.
        // Enrolments that no licensed pathway claims are recorded with a NULL
        // pathway. The original NOT NULL constraint made those inserts throw,
        // and the observer swallowed the error, so the enrolment table stayed
        // empty on any site with no pathway licensed yet.
        $table = new xmldb_table('local_educheckoutsms_core_enrolments');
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

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026062600, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026062903) {
        // Add issue-time snapshot columns to the certificate log. The verifier
        // reports these frozen names so a later rename of the holder or course
        // cannot make it disagree with the immutable issued document. The columns
        // are nullable with no default: XMLDB rejects a CHAR NOT NULL column with
        // an empty-string default, and existing rows have no name to backfill.
        $table = new xmldb_table('local_educheckoutsms_core_certificates');

        $holdername = new xmldb_field('holdername', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'code');
        if (!$dbman->field_exists($table, $holdername)) {
            $dbman->add_field($table, $holdername);
        }

        $coursename = new xmldb_field('coursename', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'holdername');
        if (!$dbman->field_exists($table, $coursename)) {
            $dbman->add_field($table, $coursename);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026062903, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026070901) {
        // Add the processed-Stripe-events table: the webhook handler records
        // each event that changed the ledger, giving replay deduplication and
        // an audit trail of what settled or refunded each payment.
        $table = new xmldb_table('local_educheckoutsms_core_stripe_events');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('eventid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('eventtype', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('paymentid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key(
            'fk_paymentid',
            XMLDB_KEY_FOREIGN,
            ['paymentid'],
            'local_educheckoutsms_core_payments',
            ['id']
        );

        $table->add_index('idx_eventid', XMLDB_INDEX_UNIQUE, ['eventid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026070901, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071006) {
        // Add the purpose column to the payment ledger so licence purchases are
        // distinguishable from course payments. The checkout in-flight lock uses
        // it to refuse a second licence checkout for a pathway while one is still
        // pending. Existing rows default to 'course'.
        $table = new xmldb_table('local_educheckoutsms_core_payments');
        $field = new xmldb_field(
            'purpose',
            XMLDB_TYPE_CHAR,
            '20',
            null,
            XMLDB_NOTNULL,
            null,
            'course',
            'pathway'
        );

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071006, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071100) {
        // Add the certificate/transcript template store. Admins author layouts
        // here; the built-in engine resolves and renders them, falling back to
        // the hard-coded layout when none applies. Templates are site
        // configuration, so the table stays out of the learner Privacy provider.
        $table = new xmldb_table('local_educheckoutsms_core_certtemplates');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, 'Untitled');
        $table->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'certificate');
        $table->add_field('pathway', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('isdefault', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('bodyhtml', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('css', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $table->add_index('idx_type_pathway', XMLDB_INDEX_NOTUNIQUE, ['type', 'pathway']);
        $table->add_index('idx_type_default', XMLDB_INDEX_NOTUNIQUE, ['type', 'isdefault']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071100, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071200) {
        // Add the tax-invoice table. Each settled payment can produce one
        // invoice (unique paymentid); the buyer/seller identity and amounts are
        // snapshotted so the issued invoice is an immutable legal record. The
        // rendered PDF lives in the 'invoice' file area keyed by row id.
        $table = new xmldb_table('local_educheckoutsms_core_invoices');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('paymentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sequence', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('invoicenumber', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('buyername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('buyeremail', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('sellername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('sellerabn', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('selleraddress', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('description', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('amount', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('gst', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('currency', XMLDB_TYPE_CHAR, '3', null, XMLDB_NOTNULL, null, 'AUD');
        $table->add_field('pathway', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        // A foreign-unique key gives both the FK index and the one-invoice-per-payment
        // uniqueness. A separate unique index on paymentid would collide with this
        // key on identical fields, which XMLDB rejects on the upgrade path.
        $table->add_key(
            'fk_paymentid',
            XMLDB_KEY_FOREIGN_UNIQUE,
            ['paymentid'],
            'local_educheckoutsms_core_payments',
            ['id']
        );
        $table->add_key('fk_userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

        // No idx_paymentid / idx_userid: the keys above already index those
        // columns, and a duplicate index on identical fields collides.
        $table->add_index('idx_sequence', XMLDB_INDEX_UNIQUE, ['sequence']);
        $table->add_index('idx_invoicenumber', XMLDB_INDEX_UNIQUE, ['invoicenumber']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071200, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071203) {
        // Add the receivables ledger: charges (what a student owes) and
        // allocations (how a settled payment is applied across charges). Unique
        // foreign keys use foreign-unique and composite indexes avoid the
        // key/index collision that breaks the upgrade path (a single-field index
        // duplicating a foreign key's fields is rejected).
        $charges = new xmldb_table('local_educheckoutsms_core_charges');

        $charges->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $charges->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $charges->add_field('amount', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $charges->add_field('description', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $charges->add_field('pathway', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $charges->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $charges->add_field('duedate', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $charges->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'outstanding');
        $charges->add_field('source', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'manual');
        $charges->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $charges->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $charges->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $charges->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $charges->add_key('fk_userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $charges->add_key('fk_courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $charges->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $charges->add_index('idx_userid_status', XMLDB_INDEX_NOTUNIQUE, ['userid', 'status']);
        $charges->add_index('idx_status', XMLDB_INDEX_NOTUNIQUE, ['status']);

        if (!$dbman->table_exists($charges)) {
            $dbman->create_table($charges);
        }

        $allocations = new xmldb_table('local_educheckoutsms_core_allocations');

        $allocations->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $allocations->add_field('paymentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $allocations->add_field('chargeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $allocations->add_field('amount', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $allocations->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $allocations->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $allocations->add_key(
            'fk_paymentid',
            XMLDB_KEY_FOREIGN,
            ['paymentid'],
            'local_educheckoutsms_core_payments',
            ['id']
        );
        $allocations->add_key(
            'fk_chargeid',
            XMLDB_KEY_FOREIGN,
            ['chargeid'],
            'local_educheckoutsms_core_charges',
            ['id']
        );

        $allocations->add_index('idx_payment_charge', XMLDB_INDEX_UNIQUE, ['paymentid', 'chargeid']);

        if (!$dbman->table_exists($allocations)) {
            $dbman->create_table($allocations);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071203, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071205) {
        // Add fee structures (rules that auto-assess charges) and link each
        // auto-assessed charge back to the structure that created it, so a
        // re-enrolment does not charge the same fee twice. Composite indexes
        // only, so the upgrade path has no key/index collision.
        $charges = new xmldb_table('local_educheckoutsms_core_charges');
        $feestructureid = new xmldb_field(
            'feestructureid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            null,
            null,
            null,
            'courseid'
        );
        if (!$dbman->field_exists($charges, $feestructureid)) {
            $dbman->add_field($charges, $feestructureid);
        }

        $index = new xmldb_index('idx_feestructureid', XMLDB_INDEX_NOTUNIQUE, ['feestructureid']);
        if (!$dbman->index_exists($charges, $index)) {
            $dbman->add_index($charges, $index);
        }

        $structures = new xmldb_table('local_educheckoutsms_core_feestructures');

        $structures->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $structures->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, 'Untitled');
        $structures->add_field('amount', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $structures->add_field('description', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $structures->add_field('applyon', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'manual');
        $structures->add_field('pathway', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $structures->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $structures->add_field('duedays', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $structures->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $structures->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $structures->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $structures->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $structures->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $structures->add_key('fk_courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $structures->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $structures->add_index('idx_applyon_enabled', XMLDB_INDEX_NOTUNIQUE, ['applyon', 'enabled']);
        $structures->add_index('idx_pathway', XMLDB_INDEX_NOTUNIQUE, ['pathway']);

        if (!$dbman->table_exists($structures)) {
            $dbman->create_table($structures);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071205, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071209) {
        // Add account-adjustment rules (discounts, scholarships, fines) and the
        // log of adjustments they apply to charges. Composite indexes only, so
        // the upgrade path has no key/index collision.
        $rules = new xmldb_table('local_educheckoutsms_core_adjustrules');

        $rules->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $rules->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, 'Untitled');
        $rules->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'discount');
        $rules->add_field('method', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'percent');
        $rules->add_field('value', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $rules->add_field('pathway', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $rules->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $rules->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $rules->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $rules->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $rules->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $rules->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $rules->add_key('fk_courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $rules->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $rules->add_index('idx_type_enabled', XMLDB_INDEX_NOTUNIQUE, ['type', 'enabled']);
        $rules->add_index('idx_pathway', XMLDB_INDEX_NOTUNIQUE, ['pathway']);

        if (!$dbman->table_exists($rules)) {
            $dbman->create_table($rules);
        }

        $adjustments = new xmldb_table('local_educheckoutsms_core_adjustments');

        $adjustments->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $adjustments->add_field('chargeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $adjustments->add_field('ruleid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $adjustments->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'discount');
        $adjustments->add_field('amount', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $adjustments->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $adjustments->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $adjustments->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $adjustments->add_key(
            'fk_chargeid',
            XMLDB_KEY_FOREIGN,
            ['chargeid'],
            'local_educheckoutsms_core_charges',
            ['id']
        );

        $adjustments->add_index('idx_charge_rule', XMLDB_INDEX_NOTUNIQUE, ['chargeid', 'ruleid']);

        if (!$dbman->table_exists($adjustments)) {
            $dbman->create_table($adjustments);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071209, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071211) {
        // Add course applications (the admissions foundation). Composite index
        // only, so the upgrade path has no key/index collision.
        $applications = new xmldb_table('local_educheckoutsms_core_applications');

        $applications->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $applications->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $applications->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $applications->add_field('pathway', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $applications->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'submitted');
        $applications->add_field('message', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $applications->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $applications->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $applications->add_field('timesubmitted', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $applications->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $applications->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $applications->add_key('fk_userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $applications->add_key('fk_courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $applications->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $applications->add_index('idx_userid_status', XMLDB_INDEX_NOTUNIQUE, ['userid', 'status']);
        $applications->add_index('idx_status', XMLDB_INDEX_NOTUNIQUE, ['status']);

        if (!$dbman->table_exists($applications)) {
            $dbman->create_table($applications);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071211, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071214) {
        // Add the per-course admissions capacity (the waitlist foundation). A
        // unique foreign key on courseid doubles as the lookup index, so there
        // is no separate single-field index to collide with it.
        $caps = new xmldb_table('local_educheckoutsms_core_admissioncaps');

        $caps->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $caps->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $caps->add_field('capacity', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $caps->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $caps->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $caps->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $caps->add_key('fk_courseid', XMLDB_KEY_FOREIGN_UNIQUE, ['courseid'], 'course', ['id']);
        $caps->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        if (!$dbman->table_exists($caps)) {
            $dbman->create_table($caps);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071214, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071215) {
        // Add guardian↔learner links (the guardian-portal foundation). A unique
        // composite index guarantees one link per pair; it does not collide with
        // the single-field foreign keys.
        $guardians = new xmldb_table('local_educheckoutsms_core_guardians');

        $guardians->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $guardians->add_field('guardianid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $guardians->add_field('learnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $guardians->add_field('relationship', XMLDB_TYPE_CHAR, '32', null, null, null, null);
        $guardians->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $guardians->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $guardians->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $guardians->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $guardians->add_key('fk_guardianid', XMLDB_KEY_FOREIGN, ['guardianid'], 'user', ['id']);
        $guardians->add_key('fk_learnerid', XMLDB_KEY_FOREIGN, ['learnerid'], 'user', ['id']);
        $guardians->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $guardians->add_index('idx_guardian_learner', XMLDB_INDEX_UNIQUE, ['guardianid', 'learnerid']);

        if (!$dbman->table_exists($guardians)) {
            $dbman->create_table($guardians);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071215, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071218) {
        // Log of guardian arrears alerts already sent. A unique composite index
        // (guardianid, chargeid) keeps alerts idempotent — one per guardian per
        // overdue charge — and does not collide with the single-field foreign
        // keys.
        $alerts = new xmldb_table('local_educheckoutsms_core_guardianalerts');

        $alerts->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $alerts->add_field('guardianid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $alerts->add_field('learnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $alerts->add_field('chargeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $alerts->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $alerts->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $alerts->add_key('fk_guardianid', XMLDB_KEY_FOREIGN, ['guardianid'], 'user', ['id']);
        $alerts->add_key('fk_learnerid', XMLDB_KEY_FOREIGN, ['learnerid'], 'user', ['id']);
        $alerts->add_key(
            'fk_chargeid',
            XMLDB_KEY_FOREIGN,
            ['chargeid'],
            'local_educheckoutsms_core_charges',
            ['id']
        );

        $alerts->add_index('idx_guardianalert_charge', XMLDB_INDEX_UNIQUE, ['guardianid', 'chargeid']);

        if (!$dbman->table_exists($alerts)) {
            $dbman->create_table($alerts);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071218, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071220) {
        // Add a consent state to guardian links. A default of 'granted' means
        // every existing link stays active (grandfathered) — only new links
        // created while consent is required start 'pending'.
        $guardians = new xmldb_table('local_educheckoutsms_core_guardians');
        $field = new xmldb_field(
            'consentstatus',
            XMLDB_TYPE_CHAR,
            '16',
            null,
            XMLDB_NOTNULL,
            null,
            'granted',
            'relationship'
        );

        if (!$dbman->field_exists($guardians, $field)) {
            $dbman->add_field($guardians, $field);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071220, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071221) {
        // Add bookable timetabling resources (rooms, equipment, faculty). A
        // shared-configuration table, so only the authoring reference is
        // per-user; an index on type keeps the by-kind listings quick.
        $resources = new xmldb_table('local_educheckoutsms_core_resources');

        $resources->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $resources->add_field('type', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $resources->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $resources->add_field('capacity', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $resources->add_field('location', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $resources->add_field('active', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
        $resources->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $resources->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $resources->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $resources->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $resources->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $resources->add_index('idx_resource_type', XMLDB_INDEX_NOTUNIQUE, ['type']);

        if (!$dbman->table_exists($resources)) {
            $dbman->create_table($resources);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071221, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071222) {
        // Add scheduled sessions booked against a resource. The composite index
        // on (resourceid, starttime) serves both the conflict check and the
        // per-resource timetable listing; it is distinct from the single-field
        // foreign keys.
        $sessions = new xmldb_table('local_educheckoutsms_core_sessions');

        $sessions->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $sessions->add_field('resourceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $sessions->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $sessions->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $sessions->add_field('starttime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $sessions->add_field('endtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $sessions->add_field('notes', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $sessions->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $sessions->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $sessions->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $sessions->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $sessions->add_key(
            'fk_resourceid',
            XMLDB_KEY_FOREIGN,
            ['resourceid'],
            'local_educheckoutsms_core_resources',
            ['id']
        );
        $sessions->add_key('fk_courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $sessions->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $sessions->add_index('idx_session_resource_start', XMLDB_INDEX_NOTUNIQUE, ['resourceid', 'starttime']);

        if (!$dbman->table_exists($sessions)) {
            $dbman->create_table($sessions);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071222, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071224) {
        // Distinguish exams from classes on a session. A default of 'class'
        // classifies every existing session, so the exam clash report can filter
        // to exams without a data backfill.
        $sessions = new xmldb_table('local_educheckoutsms_core_sessions');
        $field = new xmldb_field(
            'sessiontype',
            XMLDB_TYPE_CHAR,
            '16',
            null,
            XMLDB_NOTNULL,
            null,
            'class',
            'title'
        );

        if (!$dbman->field_exists($sessions, $field)) {
            $dbman->add_field($sessions, $field);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071224, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071300) {
        // Add per-learner attendance marks against a scheduled session. The
        // composite unique index on (sessionid, userid) enforces one mark per
        // learner per session and is distinct from the single-field foreign keys.
        $attendance = new xmldb_table('local_educheckoutsms_core_attendance');

        $attendance->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $attendance->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $attendance->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $attendance->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'present');
        $attendance->add_field('remarks', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $attendance->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $attendance->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $attendance->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $attendance->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $attendance->add_key(
            'fk_sessionid',
            XMLDB_KEY_FOREIGN,
            ['sessionid'],
            'local_educheckoutsms_core_sessions',
            ['id']
        );
        $attendance->add_key('fk_userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $attendance->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        $attendance->add_index('idx_attendance_session_user', XMLDB_INDEX_UNIQUE, ['sessionid', 'userid']);

        if (!$dbman->table_exists($attendance)) {
            $dbman->create_table($attendance);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071300, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071303) {
        // Add the guardian absence-alert log. The composite unique index on
        // (guardianid, attendanceid) keeps alerts idempotent — one per guardian
        // per absence mark — and is distinct from the single-field foreign keys.
        $alerts = new xmldb_table('local_educheckoutsms_core_absencealerts');

        $alerts->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $alerts->add_field('guardianid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $alerts->add_field('learnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $alerts->add_field('attendanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $alerts->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $alerts->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $alerts->add_key('fk_guardianid', XMLDB_KEY_FOREIGN, ['guardianid'], 'user', ['id']);
        $alerts->add_key('fk_learnerid', XMLDB_KEY_FOREIGN, ['learnerid'], 'user', ['id']);
        $alerts->add_key(
            'fk_attendanceid',
            XMLDB_KEY_FOREIGN,
            ['attendanceid'],
            'local_educheckoutsms_core_attendance',
            ['id']
        );

        $alerts->add_index('idx_absencealert_mark', XMLDB_INDEX_UNIQUE, ['guardianid', 'attendanceid']);

        if (!$dbman->table_exists($alerts)) {
            $dbman->create_table($alerts);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071303, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071307) {
        // Leading single-field indexes for the analytics month trends, which
        // range-scan sessions by starttime and certificates by timecreated
        // without a leading-column predicate to ride the existing composite
        // index.
        $sessions = new xmldb_table('local_educheckoutsms_core_sessions');
        $sessionstart = new xmldb_index('idx_session_start', XMLDB_INDEX_NOTUNIQUE, ['starttime']);
        if (!$dbman->index_exists($sessions, $sessionstart)) {
            $dbman->add_index($sessions, $sessionstart);
        }

        $certificates = new xmldb_table('local_educheckoutsms_core_certificates');
        $certtime = new xmldb_index('idx_timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        if (!$dbman->index_exists($certificates, $certtime)) {
            $dbman->add_index($certificates, $certtime);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071307, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071309) {
        // Per-learner welfare profile: emergency contacts and medical/dietary
        // needs. Sensitive personal data; one row per learner.
        $table = new xmldb_table('local_educheckoutsms_core_welfare');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        // Optional CHAR columns are nullable with no default (CLAUDE.md §5.8).
        $table->add_field('emergencyname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('emergencyphone', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('emergencyrelation', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('altname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('altphone', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('altrelation', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('medical', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('allergies', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('dietary', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('doctorname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('doctorphone', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('notes', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        // A foreign-unique key gives both the FK to mdl_user and the
        // one-profile-per-learner uniqueness. A plain foreign key plus a
        // separate unique index on the same single column collide in
        // xmldb_table::add_index() on the upgrade path (fresh install from
        // install.xml tolerates it, so CI did not catch the difference — §5.7).
        $table->add_key('fk_userid', XMLDB_KEY_FOREIGN_UNIQUE, ['userid'], 'user', ['id']);
        $table->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071309, 'local', 'educheckoutsms_core');
    }

    if ($oldversion < 2026071310) {
        // Document vault: metadata for a learner's inbound documents. The file
        // itself lives in the welfaredocument file area keyed by this row's id.
        $table = new xmldb_table('local_educheckoutsms_core_documents');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        // Optional CHAR columns are nullable with no default (CLAUDE.md §5.8).
        $table->add_field('doctype', XMLDB_TYPE_CHAR, '32', null, null, null, null);
        $table->add_field('filename', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('fk_userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('fk_usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // EducheckoutSMS Platform savepoint reached.
        upgrade_plugin_savepoint(true, 2026071310, 'local', 'educheckoutsms_core');
    }

    return true;
}
