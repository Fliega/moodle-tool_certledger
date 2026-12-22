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

namespace tool_certledger\local\approval;

use tool_certledger\event\credential_issued;
use tool_certledger\event\request_created;
use tool_certledger\event\request_signed;
use tool_certledger\local\chain;
use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\approval\requests::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\approval\progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\approval\stages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\approval\audit::class)]
/**
 * Tests for requests and decisions.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\approval\requests
 * @covers     \tool_certledger\local\approval\progress
 * @covers     \tool_certledger\local\approval\stages
 * @covers     \tool_certledger\local\approval\audit
 */
final class requests_test extends \advanced_testcase {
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
     * Creates a template with two stages for managers.
     *
     * @return int
     */
    private function create_template(): int {
        $manager = $this->generator->role('manager');
        return $this->generator->create_template(['stages' => [$manager, 0, $manager]]);
    }

    /**
     * Expects that a decision is refused and nothing is written.
     *
     * @param string $error
     * @param \stdClass $request
     * @param int $version
     * @param int $stage
     */
    private function assert_refused(string $error, \stdClass $request, int $version = 1, int $stage = 1): void {
        $head = chain::head()->seq;
        try {
            requests::sign((int) $request->id, $version, $stage, 'approved');
            $this->fail('Accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
        $this->assertSame($head, chain::head()->seq);
    }

    /**
     * Two people approve, then the credential exists with the details of the request.
     */
    public function test_approve(): void {
        global $DB;
        $this->preventResetByRollback();
        $templateid = $this->create_template();
        $this->assertCount(2, stages::roles($templateid));
        $sink = $this->redirectEvents();
        $details = ['proctoringreference' => 'S-1'];
        $request = $this->generator->create_request(['templateid' => $templateid, 'details' => $details]);
        $this->assertStringNotContainsString('S-1', chain::head()->details);

        $first = $this->generator->create_approver();
        $this->setUser($first);
        $this->assertNull(requests::sign((int) $request->id, 1, 1, 'approved'));
        $this->assertSame(0, $DB->count_records(ledger::TABLE));
        $this->assert_refused('error:notapprover', $request, 1, 2);

        $this->setUser($this->generator->create_approver());
        $this->assert_refused('error:requestchanged', $request, 1, 1);
        $issue = requests::sign((int) $request->id, 1, 2, 'approved');
        $this->assertEquals($request->userid, $issue->userid);
        $this->assertSame('S-1', verifier::claims((int) $issue->id)['proctoringreference']);
        $this->assertStringNotContainsString('S-1', $issue->payload);
        $request = $DB->get_record(requests::TABLE, ['id' => $request->id]);
        $this->assertSame('approved', $request->status);
        $this->assertEquals($issue->id, $request->issueid);
        $this->assert_refused('error:requestchanged', $request, 1, 3);
        $this->assertSame([], verifier::check_ledger());

        $events = array_values(array_filter(
            array_map(fn($event): string => $event::class, $sink->get_events()),
            fn(string $class): bool => str_starts_with($class, 'tool_certledger')
        ));
        $expected = [request_created::class, request_signed::class, request_signed::class, credential_issued::class];
        $this->assertSame($expected, $events);
    }

    /**
     * One refusal ends the request, and a new one can be made.
     */
    public function test_reject(): void {
        global $DB;
        $this->preventResetByRollback();
        $request = $this->generator->create_request();
        $params = ['templateid' => $request->templateid, 'userid' => $request->userid];
        try {
            $this->generator->create_request($params);
            $this->fail('Requested twice');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:alreadyrequested', $e->errorcode);
        }
        $this->setUser($this->generator->create_approver());
        $this->assertNull(requests::sign((int) $request->id, 1, 1, 'rejected', 'Secret note'));
        $this->assertSame('rejected', $DB->get_field(requests::TABLE, 'status', ['id' => $request->id]));
        $this->assertSame(0, $DB->count_records(ledger::TABLE));
        $this->assertFalse($DB->record_exists_select(chain::TABLE, $DB->sql_like('details', '?'), ['%Secret%']));
        $this->generator->create_request($params);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * After a change of the template, approval starts again.
     */
    public function test_template_changed(): void {
        $this->preventResetByRollback();
        $templateid = $this->create_template();
        $request = $this->generator->create_request(['templateid' => $templateid]);
        $approver = $this->generator->create_approver();
        $this->setUser($approver);
        requests::sign((int) $request->id, 1, 1, 'approved');
        $this->assertSame(2, progress::of($request)->stage);

        template_manager::save((object) ['id' => $templateid, 'name' => 'Changed']);
        $this->assertSame(1, progress::of($request)->stage);
        $this->setUser($this->generator->create_approver());
        $this->assert_refused('error:requestchanged', $request, 1, 2);
        requests::sign((int) $request->id, 2, 1, 'approved');
        $this->setUser($approver);
        $issue = requests::sign((int) $request->id, 2, 2, 'approved');
        $this->assertSame('Changed', json_decode($issue->payload)->template->name);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * While credentials wait, the last stage cannot be removed; the template stays as it was.
     */
    public function test_stages_needed(): void {
        $request = $this->generator->create_request();
        $this->expectExceptionMessage(get_string('error:stagesneeded', 'tool_certledger'));
        stages::set((int) $request->templateid, []);
    }

    /**
     * Nothing is issued to someone who was suspended, or from an archived template. The approval is not recorded either.
     */
    public function test_last_approval_fails(): void {
        global $DB;
        $this->preventResetByRollback();
        $request = $this->generator->create_request();
        $this->setUser($this->generator->create_approver());
        template_manager::set_archived((int) $request->templateid, true);
        $this->assert_refused('error:archived', $request);
        template_manager::set_archived((int) $request->templateid, false);
        $DB->set_field('user', 'suspended', 1, ['id' => $request->userid]);
        $this->assert_refused('suspended', $request);
        $this->assertSame(0, $DB->count_records(requests::SIGNOFFS));
        requests::sign((int) $request->id, 1, 1, 'rejected', 'Left');
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Changes in the database.
     *
     * @return array[]
     */
    public static function changes_provider(): array {
        return [
            'recipient' => ['UPDATE {tool_certledger_requests} SET userid = 2 WHERE id = ?'],
            'refusal undone' => ["UPDATE {tool_certledger_requests} SET status = 'pending' WHERE status = 'rejected' AND id <> ?"],
            'approval undone' => ["UPDATE {tool_certledger_requests} SET status = 'pending', issueid = 0 WHERE id = ?"],
            'approver' => ['UPDATE {tool_certledger_signoffs} SET userid = 2 WHERE requestid = ?'],
            'decision deleted' => ['DELETE FROM {tool_certledger_signoffs} WHERE requestid = ?'],
            'request deleted' => ['DELETE FROM {tool_certledger_requests} WHERE id = ?'],
            'decision added' => ["INSERT INTO {tool_certledger_signoffs}
                (requestid, version, stage, roleid, userid, decision, timecreated) VALUES (?, 1, 2, 1, 2, 'approved', 1)"],
        ];
    }

    /**
     * Changes in the database are found.
     *
     * @dataProvider changes_provider
     * @param string $sql Gets the id of the approved request
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('changes_provider')]
    public function test_audit(string $sql): void {
        global $DB;
        $approved = $this->generator->create_request();
        $rejected = $this->generator->create_request();
        $this->generator->create_request();
        $this->setUser($this->generator->create_approver());
        requests::sign((int) $approved->id, 1, 1, 'approved');
        requests::sign((int) $rejected->id, 1, 1, 'rejected');
        $this->assertSame([], verifier::check_ledger());
        $DB->execute($sql, [$approved->id]);
        $this->assertNotSame([], audit::check());
    }
}
