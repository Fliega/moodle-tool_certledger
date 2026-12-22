<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace tool_certledger\local\lifecycle;

use tool_certledger\local\approval\requests;
use tool_certledger\local\chain;
use tool_certledger\local\completion_rule;
use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;
use tool_certledger\local\verifier;
use tool_certledger\output\my_page;
use tool_certledger\output\payments_page;
use tool_certledger\output\renewal_offer;
use tool_certledger\payment\service_provider;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\lifecycle\renewal_fee::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\payment\service_provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\renewal_offer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\payments_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\renewal_paid::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\renewal_refunded::class)]
/**
 * Tests for paid renewal.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\lifecycle\renewal_fee
 * @covers     \tool_certledger\payment\service_provider
 * @covers     \tool_certledger\output\renewal_offer
 * @covers     \tool_certledger\output\payments_page
 * @covers     \tool_certledger\event\renewal_paid
 * @covers     \tool_certledger\event\renewal_refunded
 */
final class renewal_fee_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an empty ledger.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * A credential with a fee for renewal, on its first day, and its holder logged in.
     *
     * @param array $template
     * @return array Credential and clock
     */
    private function create_paid(array $template = []): array {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $issue = $this->generator->create_credential(['templateid' => $this->generator->create_paid_template($template)]);
        $this->setUser((int) $issue->userid);
        return [$issue, $clock];
    }

    /**
     * Completes a course.
     *
     * @param \stdClass $issue
     * @param int $courseid
     */
    private function complete(\stdClass $issue, int $courseid): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/completion_completion.php');
        $time = \core\di::get(\core\clock::class)->time();
        (new \completion_completion(['userid' => $issue->userid, 'course' => $courseid]))->mark_complete($time);
    }

    /**
     * Status of all payments.
     *
     * @return string[]
     */
    private function statuses(): array {
        global $DB;
        return array_values($DB->get_records_menu(renewal_fee::TABLE, null, 'id', 'id, status'));
    }

    /**
     * What the holder sees about renewal of the oldest credential.
     *
     * @param \stdClass $issue
     * @return array|null
     */
    private function offer(\stdClass $issue): ?array {
        global $PAGE;
        $data = (new my_page((int) $issue->userid))->export_for_template($PAGE->get_renderer('core'));
        return end($data['credentials'])['renewal'];
    }

    /**
     * Text of the offer for a credential.
     *
     * @param int $issueid
     * @return string|null
     */
    private function offer_text(int $issueid): ?string {
        global $DB;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        return renewal_offer::export($issue)['text'] ?? null;
    }

    /**
     * Without courses, the payment is all that is needed.
     */
    public function test_renewed_at_once(): void {
        global $DB;
        [$issue, $clock] = $this->create_paid();
        $this->assertStringContainsString('25', $this->offer($issue)['text']);
        $this->assertArrayNotHasKey('pay', $this->offer($issue));

        $clock->bump(80 * DAYSECS);
        $pay = $this->offer($issue)['pay'];
        $this->assertSame([(int) $issue->id, 'Renewal: Fire safety'], [$pay['issueid'], $pay['description']]);
        $sink = $this->redirectEvents();
        $this->generator->pay_renewal($issue);
        $events = array_map(fn(\core\event\base $event): string => $event::class, $sink->get_events());
        $this->assertContains(\tool_certledger\event\renewal_paid::class, $events);
        $this->assertContains(\tool_certledger\event\credential_issued::class, $events);
        $sink->close();

        $this->assertSame(['renewed'], $this->statuses());
        $new = $DB->get_records(ledger::TABLE, ['userid' => $issue->userid], 'id DESC', '*', 0, 1);
        $new = reset($new);
        $this->assertEquals(1800000000 + 180 * DAYSECS, $new->timeexpires);
        $this->assertNull($this->offer($issue));

        // The chain cannot be changed, so it must not say who has paid.
        $entry = $DB->get_record(chain::TABLE, ['issueid' => $new->id, 'action' => 'issued'], '*', MUST_EXIST);
        $this->assertEquals(0, $entry->actorid);
        $this->assertSame('payment', json_decode($entry->details)->source);
        $this->assertSame([], verifier::check_ledger());

        // The new one can be renewed for another payment.
        $clock->bump(80 * DAYSECS);
        $this->generator->pay_renewal($new);
        $this->assertSame(3, $DB->count_records(ledger::TABLE));
    }

    /**
     * With courses, both are needed, in any order. Without payment, a completed course is not reset.
     */
    public function test_with_courses(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        [$issue, $clock] = $this->create_paid(['courses' => [$course->id], 'resetcourses' => 1]);
        $templateid = (int) $issue->templateid;
        $userid = (int) $issue->userid;
        $clock->bump(80 * DAYSECS);
        $this->complete($issue, (int) $course->id);
        $this->assertNull(completion_rule::apply($templateid, $userid));
        $this->assertSame('unpaid', renewal::run((int) $issue->id));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $userid]));

        $this->generator->pay_renewal($issue);
        $this->assertSame(['renewed'], $this->statuses());
        $latest = (int) $DB->get_field(ledger::TABLE, 'MAX(id)', []);
        $this->assertSame(2, $DB->count_records(ledger::TABLE));

        // The other way round.
        $clock->bump(80 * DAYSECS);
        $this->generator->pay_renewal((object) ['id' => $latest, 'userid' => $userid]);
        $this->assertSame(['renewed', 'pending'], $this->statuses());
        $this->assertSame(get_string('renewalpaid', 'tool_certledger'), $this->offer_text($latest));
        $DB->delete_records('course_completions', ['userid' => $userid]);
        \core_cache\cache::make('core', 'coursecompletion')->purge();
        $this->complete($issue, (int) $course->id);
        $this->assertNotNull(completion_rule::apply($templateid, $userid));
        $this->assertSame(['renewed', 'renewed'], $this->statuses());
        $entries = $DB->get_fieldset_select(chain::TABLE, 'actorid', "action = 'issued' AND issueid > ?", [$issue->id]);
        $this->assertSame([0, 0], array_map('intval', $entries));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Nobody can pay for what cannot be renewed.
     */
    public function test_not_payable(): void {
        global $DB;
        [$issue, $clock] = $this->create_paid(['gracedays' => 5]);
        $obstacle = fn(): ?string => renewal_fee::obstacle(
            $DB->get_record(ledger::TABLE, ['id' => $issue->id]),
            $DB->get_record(template_manager::TABLE, ['id' => $issue->templateid])
        );
        $this->assertSame('early', $obstacle());
        $clock->bump(104 * DAYSECS);
        $this->assertNull($obstacle());
        $payable = service_provider::get_payable('renewal', (int) $issue->id);
        $this->assertSame([25.0, 'EUR'], [$payable->get_amount(), $payable->get_currency()]);

        $tenantid = $this->generator->create_tenant(['quota' => 0]);
        $DB->set_field(template_manager::TABLE, 'tenantid', $tenantid, ['id' => $issue->templateid]);
        \tool_certledger\local\tenant\quota::change($tenantid, true, 0);
        $this->assertSame('quota', $obstacle());
        $DB->set_field(template_manager::TABLE, 'tenantid', 0, ['id' => $issue->templateid]);

        template_manager::set_archived((int) $issue->templateid, true);
        $this->assertSame('none', $obstacle());
        template_manager::set_archived((int) $issue->templateid, false);

        $clock->bump(DAYSECS);
        $this->assertSame('late', $obstacle());
        $this->expectExceptionMessage(get_string('error:notpayable', 'tool_certledger'));
        service_provider::get_payable('renewal', (int) $issue->id);
    }

    /**
     * Only the holder is asked to pay.
     */
    public function test_stranger(): void {
        [$issue, $clock] = $this->create_paid();
        $clock->bump(90 * DAYSECS);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectExceptionMessage(get_string('error:notpayable', 'tool_certledger'));
        service_provider::get_payable('renewal', (int) $issue->id);
    }

    /**
     * A second payment is kept for a refund, and one that is delivered twice counts once.
     */
    public function test_paid_twice(): void {
        global $DB, $PAGE;
        [$issue, $clock] = $this->create_paid();
        $clock->bump(90 * DAYSECS);
        $payable = service_provider::get_payable('renewal', (int) $issue->id);
        $paymentid = $this->generator->deliver_payment($issue, $payable);
        service_provider::deliver_order('renewal', (int) $issue->id, $paymentid, (int) $issue->userid);
        $this->assertSame(['renewed'], $this->statuses());
        $this->generator->deliver_payment($issue, $payable);
        $this->assertSame(['renewed', 'surplus'], $this->statuses());
        $this->assertSame(2, $DB->count_records(ledger::TABLE));

        $this->setAdminUser();
        $data = (new payments_page(0))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame([true, false], array_column($data['payments'], 'canrefund'));
        $this->assertStringContainsString('25', $data['payments'][0]['amount']);
        renewal_fee::refund($data['payments'][0]['id']);
        $this->assertSame(['renewed', 'refunded'], $this->statuses());
        $this->expectExceptionMessage(get_string('error:paymentused', 'tool_certledger'));
        renewal_fee::refund($data['payments'][1]['id']);
    }

    /**
     * After a refusal, nothing is asked for again until staff have returned the money.
     */
    public function test_approval(): void {
        global $DB;
        [$issue, $clock] = $this->create_paid();
        \tool_certledger\local\approval\stages::set((int) $issue->templateid, [$this->generator->role('manager')]);
        $clock->bump(90 * DAYSECS);
        $this->generator->pay_renewal($issue);
        $this->assertSame(['pending'], $this->statuses());
        $request = $DB->get_record(requests::TABLE, [], '*', MUST_EXIST);
        $this->assertEquals(0, $request->requesterid);
        $this->assertSame(0, renewal_fee::retry());

        $version = (int) $DB->get_field(template_manager::TABLE, 'version', ['id' => $issue->templateid]);
        $this->setUser($this->generator->create_approver());
        requests::sign((int) $request->id, $version, 1, 'rejected');
        $clock->bump(DAYSECS);
        $this->assertSame(0, renewal_fee::retry());
        $this->assertSame(1, $DB->count_records(requests::TABLE));
        renewal_fee::refund((int) $DB->get_field(renewal_fee::TABLE, 'id', []));

        $this->setUser((int) $issue->userid);
        $this->generator->pay_renewal($issue);
        $request = $DB->get_record(requests::TABLE, ['status' => 'pending'], '*', MUST_EXIST);
        $approver = $this->generator->create_approver();
        $this->setUser($approver);
        $new = requests::sign((int) $request->id, $version, 1, 'approved');
        $this->assertSame(['refunded', 'renewed'], $this->statuses());
        $actor = $DB->get_field(chain::TABLE, 'actorid', ['issueid' => $new->id, 'action' => 'issued']);
        $this->assertEquals($approver->id, $actor);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * If a credential cannot be issued, the payment stays and it is tried again.
     */
    public function test_problem(): void {
        global $DB;
        $this->preventResetByRollback();
        [$issue, $clock] = $this->create_paid();
        $clock->bump(90 * DAYSECS);
        $payable = service_provider::get_payable('renewal', (int) $issue->id);
        template_manager::set_archived((int) $issue->templateid, true);
        $this->generator->deliver_payment($issue, $payable);
        $this->assertSame(['pending'], $this->statuses());
        $this->assertStringContainsString('archived', $DB->get_field(renewal_fee::TABLE, 'problem', []));

        template_manager::set_archived((int) $issue->templateid, false);
        $this->assertSame(1, renewal_fee::retry());
        $this->assertSame(['renewed'], $this->statuses());
        $this->assertNull($DB->get_field(renewal_fee::TABLE, 'problem', []));
    }

    /**
     * Messages before the expiry name the price.
     */
    public function test_hint(): void {
        [$issue, $clock] = $this->create_paid();
        $this->assertStringContainsString('25', renewal::hint($issue));
        $this->assertStringContainsString('from', renewal::hint($issue));
        $clock->bump(80 * DAYSECS);
        $this->assertStringNotContainsString('from', renewal::hint($issue));

        $course = $this->getDataGenerator()->create_course(['fullname' => 'Extinguishers', 'enablecompletion' => 1]);
        completion_rule::set_courses((int) $issue->templateid, [(int) $course->id]);
        $this->assertStringContainsString('The renewal costs', renewal::hint($issue));
    }
}
