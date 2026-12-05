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
 * Unit tests for the EducheckoutSMS Platform audit events.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\event;

/**
 * Validates every audit event: it triggers, carries the right crud code, and
 * resolves a real name and description string.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 * @covers     \local_educheckoutsms_core\event\adjustment_rule_deleted
 * @covers     \local_educheckoutsms_core\event\attendance_mark_deleted
 * @covers     \local_educheckoutsms_core\event\certificate_template_deleted
 * @covers     \local_educheckoutsms_core\event\document_deleted
 * @covers     \local_educheckoutsms_core\event\fee_structure_deleted
 * @covers     \local_educheckoutsms_core\event\guardian_link_deleted
 * @covers     \local_educheckoutsms_core\event\payment_deallocated
 * @covers     \local_educheckoutsms_core\event\resource_deleted
 * @covers     \local_educheckoutsms_core\event\session_deleted
 */
final class events_test extends \advanced_testcase {
    /**
     * Resets the database before each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Triggers one event and asserts its class, crud code, name, and description.
     *
     * @param  string $class The event class name.
     * @param  string $crud  The expected crud code.
     * @param  array  $data  Extra create() data beyond the system context.
     * @return void
     */
    private function assert_event_fires(string $class, string $crud, array $data): void {
        $sink = $this->redirectEvents();
        $event = $class::create($data + ['context' => \context_system::instance()]);
        $event->trigger();

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf($class, $events[0]);
        $this->assertSame($crud, $events[0]->crud);
        $this->assertNotEmpty($events[0]->get_description());
        $this->assertNotEmpty($class::get_name());
    }

    /**
     * The adjustment-rule-deleted event is valid.
     *
     * @return void
     */
    public function test_adjustment_rule_deleted(): void {
        $this->assert_event_fires(adjustment_rule_deleted::class, 'd', ['objectid' => 101]);
    }

    /**
     * The attendance-mark-deleted event is valid.
     *
     * @return void
     */
    public function test_attendance_mark_deleted(): void {
        $this->assert_event_fires(attendance_mark_deleted::class, 'd', ['objectid' => 102]);
    }

    /**
     * The certificate-template-deleted event is valid.
     *
     * @return void
     */
    public function test_certificate_template_deleted(): void {
        $this->assert_event_fires(certificate_template_deleted::class, 'd', ['objectid' => 103]);
    }

    /**
     * The document-deleted event is valid.
     *
     * @return void
     */
    public function test_document_deleted(): void {
        $this->assert_event_fires(document_deleted::class, 'd', ['objectid' => 104, 'relateduserid' => 2]);
    }

    /**
     * The fee-structure-deleted event is valid.
     *
     * @return void
     */
    public function test_fee_structure_deleted(): void {
        $this->assert_event_fires(fee_structure_deleted::class, 'd', ['objectid' => 105]);
    }

    /**
     * The guardian-link-deleted event is valid.
     *
     * @return void
     */
    public function test_guardian_link_deleted(): void {
        $this->assert_event_fires(
            guardian_link_deleted::class,
            'd',
            ['objectid' => 106, 'relateduserid' => 2, 'other' => ['guardianid' => 3]]
        );
    }

    /**
     * The payment-deallocated event is valid.
     *
     * @return void
     */
    public function test_payment_deallocated(): void {
        $this->assert_event_fires(payment_deallocated::class, 'u', ['objectid' => 107, 'relateduserid' => 2]);
    }

    /**
     * The resource-deleted event is valid.
     *
     * @return void
     */
    public function test_resource_deleted(): void {
        $this->assert_event_fires(resource_deleted::class, 'd', ['objectid' => 108]);
    }

    /**
     * The session-deleted event is valid.
     *
     * @return void
     */
    public function test_session_deleted(): void {
        $this->assert_event_fires(session_deleted::class, 'd', ['objectid' => 109]);
    }
}
