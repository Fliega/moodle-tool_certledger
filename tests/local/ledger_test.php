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

namespace tool_certledger\local;

use tool_certledger\event\credential_issued;
use tool_certledger\event\credential_revoked;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\ledger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\chain::class)]
/**
 * Tests for issuing and revoking.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\ledger
 * @covers     \tool_certledger\local\chain
 */
final class ledger_test extends \advanced_testcase {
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
     * A credential contains the template as it was, and no personal details.
     */
    public function test_issue(): void {
        $clock = $this->mock_clock_with_frozen();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $templateid = $this->generator->create_template(['validitydays' => 30]);
        $sink = $this->redirectEvents();
        $issue = ledger::issue($templateid, (int) $user->id);
        template_manager::save((object) ['id' => $templateid, 'name' => 'Changed', 'validitydays' => 1]);

        $payload = json_decode($issue->payload);
        $this->assertSame('Fire safety', $payload->template->name);
        $this->assertSame('1.50', $payload->template->credits);
        $this->assertSame($clock->time() + 30 * DAYSECS, $payload->expires);
        $this->assertStringNotContainsString('Lovelace', $issue->payload);
        $this->assertSame('Ada Lovelace', verifier::claims($issue->id)['recipientname']);
        $this->assertTrue(verifier::is_intact(verifier::find(strtoupper($issue->code))));

        $event = $sink->get_events()[0];
        $this->assertInstanceOf(credential_issued::class, $event);
        $this->assertEquals($user->id, $event->relateduserid);
    }

    /**
     * A template with stages cannot be used without approval.
     */
    public function test_issue_needs_approval(): void {
        $templateid = $this->generator->create_template(['stages' => [$this->generator->role('manager')]]);
        $this->expectExceptionMessage(get_string('error:needsapproval', 'tool_certledger'));
        $this->generator->create_credential(['templateid' => $templateid]);
    }

    /**
     * Nobody gets a second credential while the first is valid.
     */
    public function test_issue_again(): void {
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen();
        $templateid = $this->generator->create_template(['validitydays' => 1]);
        $first = $this->generator->create_credential(['templateid' => $templateid]);
        try {
            ledger::issue($templateid, (int) $first->userid);
            $this->fail('Issued twice');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:alreadyissued', $e->errorcode);
        }
        $clock->bump(DAYSECS);
        $this->assertSame('expired', ledger::status($first));
        ledger::issue($templateid, (int) $first->userid);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * The grace period is frozen like the expiry, and renewal follows the template.
     */
    public function test_grace_and_renewal(): void {
        $clock = $this->mock_clock_with_frozen();
        $templateid = $this->generator->create_template(['validitydays' => 100, 'gracedays' => 10, 'renewaldays' => 20]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame($clock->time() + 110 * DAYSECS, json_decode($issue->payload)->graceuntil);
        $clock->bump(80 * DAYSECS - 1);
        $this->assertTrue(ledger::has_valid($templateid, (int) $issue->userid));
        $clock->bump(1);
        $this->assertFalse(ledger::has_valid($templateid, (int) $issue->userid));
        ledger::issue($templateid, (int) $issue->userid);
        $this->assertTrue(ledger::has_valid($templateid, (int) $issue->userid));

        $clock->bump(20 * DAYSECS);
        $this->assertSame('grace', ledger::status($issue));
        $clock->bump(10 * DAYSECS);
        $this->assertSame('expired', ledger::status($issue));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Nothing can be issued from an archived template, and nothing is left behind.
     */
    public function test_issue_archived(): void {
        global $DB;
        $this->preventResetByRollback();
        $templateid = $this->generator->create_template();
        template_manager::set_archived($templateid, true);
        try {
            $this->generator->create_credential(['templateid' => $templateid]);
            $this->fail('Issued from an archived template');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:archived', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records(chain::TABLE));
        // The lock is free again.
        $this->generator->create_credential();
    }

    /**
     * Suspended users get nothing.
     */
    public function test_issue_suspended(): void {
        $user = $this->getDataGenerator()->create_user(['suspended' => 1]);
        $this->expectException(\moodle_exception::class);
        $this->generator->create_credential(['userid' => $user->id]);
    }

    /**
     * A revocation is final.
     */
    public function test_revoke(): void {
        $issue = $this->generator->create_credential();
        $sink = $this->redirectEvents();
        ledger::revoke($issue->id, 'fraud', 'Somebody else took the test');
        $this->assertInstanceOf(credential_revoked::class, $sink->get_events()[0]);

        $issue = verifier::find($issue->code);
        $this->assertSame('revoked', ledger::status($issue));
        $this->assertTrue(verifier::is_intact($issue));
        $this->assertStringNotContainsString('Somebody', chain::head()->details);

        $this->expectExceptionMessage(get_string('error:alreadyrevoked', 'tool_certledger'));
        ledger::revoke((int) $issue->id, 'error');
    }

    /**
     * Only known reasons are accepted.
     */
    public function test_revoke_unknown_reason(): void {
        $issue = $this->generator->create_credential();
        $this->expectException(\coding_exception::class);
        ledger::revoke($issue->id, 'nonsense');
    }

    /**
     * The first entry starts the chain, every other one points to the one before it.
     */
    public function test_chain(): void {
        global $DB;
        $this->setAdminUser();
        $issue = $this->generator->create_credential();
        ledger::revoke($issue->id, 'other');
        [$first, $second] = array_values($DB->get_records(chain::TABLE, null, 'seq'));
        $this->assertSame(chain::GENESIS, $first->previoushash);
        $this->assertSame($first->entryhash, $second->previoushash);
        $this->assertEquals(get_admin()->id, $second->actorid);
    }
}
