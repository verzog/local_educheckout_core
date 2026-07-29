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
 * Unit tests for the EducheckoutSMS Platform privacy provider.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_educheckoutsms_core\admission\application_manager;
use local_educheckoutsms_core\certificate\manager;
use local_educheckoutsms_core\guardian\guardian_manager;

/**
 * Tests for the privacy provider.
 *
 * Exercises every table named in the discovery and deletion SQL. Because the
 * queries name the database tables directly, a wrong table name surfaces here
 * as a dml_exception — these tests guard against that class of regression.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * get_metadata() describes the personal data the plugin stores.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $collection = new collection('local_educheckoutsms_core');
        $result     = provider::get_metadata($collection);

        $this->assertSame($collection, $result);

        $tables = [];
        foreach ($result->get_collection() as $item) {
            $tables[] = $item->get_name();
        }

        // Every backing table that stores personal data must be declared.
        $this->assertEqualsCanonicalizing(
            [
                'local_educheckoutsms_core_users',
                'local_educheckoutsms_core_enrolments',
                'local_educheckoutsms_core_payments',
                'local_educheckoutsms_core_invoices',
                'local_educheckoutsms_core_charges',
                'local_educheckoutsms_core_allocations',
                'local_educheckoutsms_core_stripe_events',
                'local_educheckoutsms_core_certificates',
                'local_educheckoutsms_core_certtemplates',
                'local_educheckoutsms_core_feestructures',
                'local_educheckoutsms_core_adjustments',
                'local_educheckoutsms_core_adjustrules',
                'local_educheckoutsms_core_admissioncaps',
                'local_educheckoutsms_core_applications',
                'local_educheckoutsms_core_guardians',
                'local_educheckoutsms_core_guardianalerts',
                'local_educheckoutsms_core_resources',
                'local_educheckoutsms_core_sessions',
                'local_educheckoutsms_core_attendance',
                'local_educheckoutsms_core_absencealerts',
                'local_educheckoutsms_core_welfare',
                'local_educheckoutsms_core_documents',
            ],
            $tables
        );
    }

    /**
     * A template author is discovered and anonymised, not deleted with the layout.
     *
     * @return void
     */
    public function test_template_author_discovered_and_anonymised(): void {
        global $DB;

        $this->resetAfterTest();

        $author = $this->getDataGenerator()->create_user();
        $templateid = $this->seed_template_row($author->id);

        // The author is discoverable both by context and within the context.
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($author->id)->get_contextids()
        );
        $userlist = new userlist(\context_system::instance(), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);
        // Loose comparison: userlist ids come back as strings from some databases.
        $this->assertContainsEquals($author->id, $userlist->get_userids());

        $contextlist = new approved_contextlist(
            \core_user::get_user($author->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        // The shared template survives; only the authorship link is cleared.
        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_certtemplates', ['id' => $templateid]));
        $this->assertEquals(0, $DB->get_field('local_educheckoutsms_core_certtemplates', 'usermodified', ['id' => $templateid]));
    }

    /**
     * A fee-structure author is discovered and anonymised, not deleted with the rule.
     *
     * @return void
     */
    public function test_feestructure_author_discovered_and_anonymised(): void {
        global $DB;

        $this->resetAfterTest();

        $author = $this->getDataGenerator()->create_user();
        $structureid = $this->seed_feestructure_row($author->id);

        // The author is discoverable both by context and within the context.
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($author->id)->get_contextids()
        );
        $userlist = new userlist(\context_system::instance(), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);
        // Loose comparison: userlist ids come back as strings from some databases.
        $this->assertContainsEquals($author->id, $userlist->get_userids());

        $contextlist = new approved_contextlist(
            \core_user::get_user($author->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        // The shared fee structure survives; only the authorship link is cleared.
        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_feestructures', ['id' => $structureid]));
        $this->assertEquals(0, $DB->get_field('local_educheckoutsms_core_feestructures', 'usermodified', ['id' => $structureid]));
    }

    /**
     * A fee-structure author's export includes the structures they authored.
     *
     * @return void
     */
    public function test_feestructure_author_exported(): void {
        $this->resetAfterTest();
        writer::reset();

        $author = $this->getDataGenerator()->create_user();
        $structureid = $this->seed_feestructure_row($author->id);

        $contextlist = new approved_contextlist(
            \core_user::get_user($author->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::export_user_data($contextlist);

        $writer = writer::with_context(\context_system::instance());
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data([
            get_string('pluginname', 'local_educheckoutsms_core'),
            'Fee structures',
        ]);
        $this->assertNotEmpty($data->records);
        $this->assertEquals($structureid, (int) reset($data->records)->id);
    }

    /**
     * A course-capacity author is discovered and anonymised, not deleted.
     *
     * @return void
     */
    public function test_admissioncap_author_discovered_and_anonymised(): void {
        global $DB;

        $this->resetAfterTest();

        $author = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($author);
        application_manager::set_capacity((int) $course->id, 10);

        // The author is discoverable both by context and within the context.
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($author->id)->get_contextids()
        );
        $userlist = new userlist(\context_system::instance(), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);
        $this->assertContainsEquals($author->id, $userlist->get_userids());

        $contextlist = new approved_contextlist(
            \core_user::get_user($author->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        // The shared capacity row survives; only the authorship link is cleared.
        $this->assertTrue(
            $DB->record_exists('local_educheckoutsms_core_admissioncaps', ['courseid' => $course->id])
        );
        $this->assertEquals(
            0,
            (int) $DB->get_field('local_educheckoutsms_core_admissioncaps', 'usermodified', ['courseid' => $course->id])
        );
    }

    /**
     * A guardian link is discovered for, and erased with, either party.
     *
     * @return void
     */
    public function test_guardian_link_erased_with_either_party(): void {
        global $DB;

        $this->resetAfterTest();

        $guardian = $this->getDataGenerator()->create_user();
        $learner  = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        guardian_manager::link((int) $guardian->id, (int) $learner->id, 'parent');

        // Both the guardian and the learner are discoverable via the link.
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($guardian->id)->get_contextids()
        );
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($learner->id)->get_contextids()
        );

        // Erasing the guardian removes the link entirely (it is the learner's
        // data too, but a link with no guardian is meaningless).
        $contextlist = new approved_contextlist(
            \core_user::get_user($guardian->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        $this->assertFalse(
            $DB->record_exists('local_educheckoutsms_core_guardians', ['guardianid' => $guardian->id])
        );
    }

    /**
     * A guardian-link author is anonymised, not deleted with the link.
     *
     * @return void
     */
    public function test_guardian_link_author_anonymised(): void {
        global $DB;

        $this->resetAfterTest();

        $guardian = $this->getDataGenerator()->create_user();
        $learner  = $this->getDataGenerator()->create_user();
        $author   = $this->getDataGenerator()->create_user();

        // The author links two other users, so the author is only the actor.
        $this->setUser($author);
        $id = guardian_manager::link((int) $guardian->id, (int) $learner->id);

        writer::reset();
        $contextlist = new approved_contextlist(
            \core_user::get_user($author->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );

        // The author's export shows only their audit trail for the link, never
        // the two other users' identities.
        provider::export_user_data($contextlist);
        $audit = writer::with_context(\context_system::instance())->get_data([
            get_string('pluginname', 'local_educheckoutsms_core'),
            'Guardian links created',
        ]);
        $this->assertNotEmpty($audit->records);
        $first = reset($audit->records);
        $this->assertObjectNotHasProperty('guardianid', $first);
        $this->assertObjectNotHasProperty('learnerid', $first);

        provider::delete_data_for_user($contextlist);

        // The link between the other two users survives; only the authorship
        // reference is cleared.
        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_guardians', ['id' => $id]));
        $this->assertEquals(
            0,
            (int) $DB->get_field('local_educheckoutsms_core_guardians', 'usermodified', ['id' => $id])
        );
    }

    /**
     * get_contexts_for_userid() returns the system context only for users with data.
     *
     * @return void
     */
    public function test_get_contexts_for_userid(): void {
        $this->resetAfterTest();

        // Seed each backing table for a different user — discovery must find
        // all of them, not only users with an identity (users-table) row.
        $viausers   = $this->getDataGenerator()->create_user();
        $viaenrol   = $this->getDataGenerator()->create_user();
        $viapayment = $this->getDataGenerator()->create_user();
        $viacert    = $this->getDataGenerator()->create_user();
        $nodata     = $this->getDataGenerator()->create_user();

        $this->seed_users_row($viausers->id);
        $this->seed_enrolments_row($viaenrol->id);
        $this->seed_payments_row($viapayment->id);
        $this->seed_certificates_row($viacert->id);

        $systemcontextid = \context_system::instance()->id;

        foreach ([$viausers, $viaenrol, $viapayment, $viacert] as $user) {
            $this->assertEqualsCanonicalizing(
                [$systemcontextid],
                provider::get_contexts_for_userid($user->id)->get_contextids()
            );
        }

        // A user with no plugin data resolves to no contexts.
        $this->assertEmpty(provider::get_contexts_for_userid($nodata->id)->get_contextids());
    }

    /**
     * get_users_in_context() finds users across all four backing tables.
     *
     * @return void
     */
    public function test_get_users_in_context_spans_all_tables(): void {
        $this->resetAfterTest();

        $useronly = $this->getDataGenerator()->create_user();
        $enrolled = $this->getDataGenerator()->create_user();
        $payer    = $this->getDataGenerator()->create_user();
        $awarded  = $this->getDataGenerator()->create_user();

        $this->seed_users_row($useronly->id);
        $this->seed_enrolments_row($enrolled->id);
        $this->seed_payments_row($payer->id);
        $this->seed_certificates_row($awarded->id);

        $userlist = new userlist(\context_system::instance(), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);

        $this->assertEqualsCanonicalizing(
            [$useronly->id, $enrolled->id, $payer->id, $awarded->id],
            $userlist->get_userids()
        );
    }

    /**
     * get_users_in_context() ignores contexts other than the system context.
     *
     * @return void
     */
    public function test_get_users_in_context_ignores_non_system_context(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $this->seed_users_row($user->id);

        $userlist = new userlist(\context_course::instance($course->id), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);

        $this->assertEmpty($userlist->get_userids());
    }

    /**
     * delete_data_for_all_users_in_context() clears every backing table.
     *
     * @return void
     */
    public function test_delete_data_for_all_users_in_context(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        $this->seed_all_tables($user->id);

        provider::delete_data_for_all_users_in_context(\context_system::instance());

        $this->assert_no_rows($user->id);
    }

    /**
     * delete_data_for_user() removes only the target user's rows.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        $this->resetAfterTest();

        $target   = $this->getDataGenerator()->create_user();
        $retained = $this->getDataGenerator()->create_user();
        $this->seed_all_tables($target->id);
        $this->seed_all_tables($retained->id);

        $contextlist = new approved_contextlist(
            \core_user::get_user($target->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        $this->assert_no_rows($target->id);
        $this->assert_all_rows_present($retained->id);
    }

    /**
     * delete_data_for_users() removes only the approved users' rows.
     *
     * @return void
     */
    public function test_delete_data_for_users(): void {
        $this->resetAfterTest();

        $deleted1 = $this->getDataGenerator()->create_user();
        $deleted2 = $this->getDataGenerator()->create_user();
        $retained = $this->getDataGenerator()->create_user();
        $this->seed_all_tables($deleted1->id);
        $this->seed_all_tables($deleted2->id);
        $this->seed_all_tables($retained->id);

        $approved = new approved_userlist(
            \context_system::instance(),
            'local_educheckoutsms_core',
            [$deleted1->id, $deleted2->id]
        );
        provider::delete_data_for_users($approved);

        $this->assert_no_rows($deleted1->id);
        $this->assert_no_rows($deleted2->id);
        $this->assert_all_rows_present($retained->id);
    }

    /**
     * Erasing a user also removes their stored certificate documents.
     *
     * @return void
     */
    public function test_delete_data_for_user_removes_certificate_files(): void {
        $this->resetAfterTest();

        $target   = $this->getDataGenerator()->create_user();
        $retained = $this->getDataGenerator()->create_user();

        $targetcert   = manager::issue($target->id);
        $retainedcert = manager::issue($retained->id);

        $this->assertCount(1, $this->certificate_files($targetcert->id));
        $this->assertCount(1, $this->certificate_files($retainedcert->id));

        $contextlist = new approved_contextlist(
            \core_user::get_user($target->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        // The erased user's stored document is gone; the other user's remains.
        $this->assertCount(0, $this->certificate_files($targetcert->id));
        $this->assertCount(1, $this->certificate_files($retainedcert->id));
    }

    /**
     * An applicant's application is discovered, exported, and erased.
     *
     * @return void
     */
    public function test_application_applicant_data_roundtrip(): void {
        global $DB;

        $this->resetAfterTest();
        writer::reset();
        set_config('admissions_enabled', 1, 'local_educheckoutsms_core');

        $applicant = $this->getDataGenerator()->create_user();
        $course    = $this->getDataGenerator()->create_course();
        \local_educheckoutsms_core\admission\application_manager::create(
            (int) $applicant->id,
            (int) $course->id,
            'Please consider me.'
        );

        // Discovery finds the applicant by context and within the context.
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($applicant->id)->get_contextids()
        );
        $userlist = new userlist(\context_system::instance(), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);
        $this->assertContainsEquals($applicant->id, $userlist->get_userids());

        $contextlist = new approved_contextlist(
            \core_user::get_user($applicant->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );

        // Export surfaces the application under its own subcontext.
        provider::export_user_data($contextlist);
        $data = writer::with_context(\context_system::instance())->get_data([
            get_string('pluginname', 'local_educheckoutsms_core'),
            'Course applications',
        ]);
        $this->assertNotEmpty($data->records);

        // Erasure removes the applicant's own application entirely.
        provider::delete_data_for_user($contextlist);
        $this->assertFalse(
            $DB->record_exists('local_educheckoutsms_core_applications', ['userid' => $applicant->id])
        );
    }

    /**
     * Erasing an applicant also removes their uploaded supporting documents.
     *
     * @return void
     */
    public function test_delete_data_for_user_removes_application_files(): void {
        $this->resetAfterTest();
        set_config('admissions_enabled', 1, 'local_educheckoutsms_core');

        $applicant = $this->getDataGenerator()->create_user();
        $retained  = $this->getDataGenerator()->create_user();
        $course    = $this->getDataGenerator()->create_course();

        $targetapp   = application_manager::create((int) $applicant->id, (int) $course->id);
        $retainedapp = application_manager::create((int) $retained->id, (int) $course->id);
        $this->create_application_file($targetapp, 'transcript.pdf');
        $this->create_application_file($retainedapp, 'transcript.pdf');

        $this->assertCount(1, $this->application_files($targetapp));
        $this->assertCount(1, $this->application_files($retainedapp));

        $contextlist = new approved_contextlist(
            \core_user::get_user($applicant->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        // The erased applicant's document is gone; the other applicant's remains.
        $this->assertCount(0, $this->application_files($targetapp));
        $this->assertCount(1, $this->application_files($retainedapp));
    }

    /**
     * A reviewer of another learner's application is anonymised, not deleted.
     *
     * @return void
     */
    public function test_application_reviewer_anonymised(): void {
        global $DB;

        $this->resetAfterTest();
        writer::reset();
        set_config('admissions_enabled', 1, 'local_educheckoutsms_core');

        $applicant = $this->getDataGenerator()->create_user();
        $reviewer  = $this->getDataGenerator()->create_user();
        $course    = $this->getDataGenerator()->create_course();

        $appid = \local_educheckoutsms_core\admission\application_manager::create(
            (int) $applicant->id,
            (int) $course->id,
            'Confidential supporting statement.'
        );

        // The reviewer acts on the applicant's application, stamping usermodified.
        $this->setUser($reviewer);
        \local_educheckoutsms_core\admission\application_manager::set_status(
            $appid,
            \local_educheckoutsms_core\admission\application_manager::STATUS_REVIEW
        );

        // The reviewer is discoverable via usermodified.
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid($reviewer->id)->get_contextids()
        );
        $userlist = new userlist(\context_system::instance(), 'local_educheckoutsms_core');
        provider::get_users_in_context($userlist);
        $this->assertContainsEquals($reviewer->id, $userlist->get_userids());

        // The reviewer's export is limited to their audit trail — which
        // application and to what status — and must not leak the applicant's
        // supporting statement or identity.
        provider::export_user_data(new approved_contextlist(
            \core_user::get_user($reviewer->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        ));
        $reviewed = writer::with_context(\context_system::instance())->get_data([
            get_string('pluginname', 'local_educheckoutsms_core'),
            'Applications reviewed',
        ]);
        $this->assertNotEmpty($reviewed->records);
        $first = reset($reviewed->records);
        $this->assertObjectHasProperty('status', $first);
        $this->assertObjectNotHasProperty('message', $first);
        $this->assertObjectNotHasProperty('userid', $first);

        // Erasing the reviewer keeps the applicant's application but clears the
        // authorship link.
        $contextlist = new approved_contextlist(
            \core_user::get_user($reviewer->id),
            'local_educheckoutsms_core',
            [\context_system::instance()->id]
        );
        provider::delete_data_for_user($contextlist);

        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_applications', ['id' => $appid]));
        $this->assertEquals(
            0,
            (int) $DB->get_field('local_educheckoutsms_core_applications', 'usermodified', ['id' => $appid])
        );
        // The applicant's own row is untouched by the reviewer's erasure.
        $this->assertTrue(
            $DB->record_exists('local_educheckoutsms_core_applications', ['userid' => $applicant->id])
        );
    }

    /**
     * Inserts a row into the extended user identity table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function seed_users_row(int $userid): void {
        global $DB;

        $now = time();
        $DB->insert_record('local_educheckoutsms_core_users', (object) [
            'userid'       => $userid,
            'pathway'      => null,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Inserts a row into the enrolment envelope table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function seed_enrolments_row(int $userid): void {
        global $DB;

        $now = time();
        $DB->insert_record('local_educheckoutsms_core_enrolments', (object) [
            'userid'       => $userid,
            'courseid'     => 0,
            'pathway'      => null,
            'status'       => 0,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Inserts a row into the payment ledger table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function seed_payments_row(int $userid): void {
        global $DB;

        $now = time();
        $DB->insert_record('local_educheckoutsms_core_payments', (object) [
            'userid'            => $userid,
            'stripe_payment_id' => 'pi_test_' . $userid,
            'amount'            => 49.95,
            'gst'               => 4.54,
            'currency'          => 'AUD',
            'status'            => 'paid',
            'pathway'           => null,
            'timecreated'       => $now,
            'timemodified'      => $now,
        ]);
    }

    /**
     * Inserts a row into the certificate issuance table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function seed_certificates_row(int $userid): void {
        global $DB;

        $now = time();
        $DB->insert_record('local_educheckoutsms_core_certificates', (object) [
            'userid'      => $userid,
            'courseid'    => null,
            'pathway'     => null,
            'templateid'  => null,
            'code'        => 'CERT-' . $userid,
            'timecreated' => $now,
            'timeexpiry'  => null,
        ]);
    }

    /**
     * Inserts a certificate template authored by the given user.
     *
     * @param  int $userid Moodle user ID of the authoring admin.
     * @return int          The template id.
     */
    private function seed_template_row(int $userid): int {
        global $DB;

        $now = time();
        return (int) $DB->insert_record('local_educheckoutsms_core_certtemplates', (object) [
            'name'         => 'Seeded',
            'type'         => 'certificate',
            'pathway'      => null,
            'isdefault'    => 0,
            'enabled'      => 1,
            'bodyhtml'     => '<p>{{holdername}}</p>',
            'css'          => '',
            'timecreated'  => $now,
            'timemodified' => $now,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Inserts a fee structure authored by the given user.
     *
     * @param  int $userid Moodle user ID of the authoring admin.
     * @return int          The fee structure id.
     */
    private function seed_feestructure_row(int $userid): int {
        global $DB;

        $now = time();
        return (int) $DB->insert_record('local_educheckoutsms_core_feestructures', (object) [
            'name'         => 'Seeded fee',
            'amount'       => 50.00,
            'description'  => null,
            'applyon'      => 'manual',
            'pathway'      => null,
            'courseid'     => null,
            'duedays'      => null,
            'enabled'      => 1,
            'timecreated'  => $now,
            'timemodified' => $now,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Seeds one row for the user in every backing table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function seed_all_tables(int $userid): void {
        $this->seed_users_row($userid);
        $this->seed_enrolments_row($userid);
        $this->seed_payments_row($userid);
        $this->seed_certificates_row($userid);
    }

    /**
     * Returns the stored documents in a certificate's file area.
     *
     * @param  int $certid Certificate record id.
     * @return array        Stored files, excluding directories.
     */
    private function certificate_files(int $certid): array {
        return get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            manager::FILEAREA,
            $certid,
            'id',
            false
        );
    }

    /**
     * Returns the stored documents in an application's file area.
     *
     * @param  int $applicationid Application record id.
     * @return array               Stored files, excluding directories.
     */
    private function application_files(int $applicationid): array {
        return get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            application_manager::FILEAREA,
            $applicationid,
            'id',
            false
        );
    }

    /**
     * Stores a supporting document against an application.
     *
     * @param  int    $applicationid Application record id.
     * @param  string $filename      The file name to create.
     * @return void
     */
    private function create_application_file(int $applicationid, string $filename): void {
        get_file_storage()->create_file_from_string(
            [
                'contextid' => \context_system::instance()->id,
                'component' => 'local_educheckoutsms_core',
                'filearea'  => application_manager::FILEAREA,
                'itemid'    => $applicationid,
                'filepath'  => '/',
                'filename'  => $filename,
            ],
            'Test document content.'
        );
    }

    /**
     * Asserts the user has no rows left in any backing table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function assert_no_rows(int $userid): void {
        global $DB;

        $this->assertFalse($DB->record_exists('local_educheckoutsms_core_users', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('local_educheckoutsms_core_enrolments', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('local_educheckoutsms_core_payments', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('local_educheckoutsms_core_certificates', ['userid' => $userid]));
    }

    /**
     * Asserts the user still has a row in every backing table.
     *
     * @param  int $userid Moodle user ID.
     * @return void
     */
    private function assert_all_rows_present(int $userid): void {
        global $DB;

        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_users', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_enrolments', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_payments', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('local_educheckoutsms_core_certificates', ['userid' => $userid]));
    }
}
