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

use tool_certledger\event\legal_hold_released;
use tool_certledger\event\legal_hold_set;
use tool_certledger\local\approval\requests;
use tool_certledger\local\document;
use tool_certledger\local\ledger;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\lifecycle\hold::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\legal_hold_set::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\legal_hold_released::class)]
/**
 * Tests for the legal hold.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\lifecycle\hold
 * @covers     \tool_certledger\event\legal_hold_set
 * @covers     \tool_certledger\event\legal_hold_released
 */
final class hold_test extends \advanced_testcase {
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
     * Erasure waits for the release, for the credential and for its request.
     */
    public function test_erasure_waits(): void {
        global $DB;
        $request = $this->generator->create_request(['details' => ['proctoringreference' => 'S-1']]);
        $this->setUser($this->generator->create_approver());
        $issue = requests::sign((int) $request->id, 1, 1, 'approved', 'Fine');
        document::get_or_create((int) $issue->id);
        hold::set((int) $issue->id, 'Case 17');
        $this->assertTrue(hold::covers((int) $issue->userid));

        ledger::erase((int) $issue->id);
        requests::erase((int) $request->id);
        $this->assertNotEmpty(verifier::claims((int) $issue->id));
        $this->assertNotEmpty(requests::details($DB->get_record(requests::TABLE, ['id' => $request->id])));
        $this->assertSame([], verifier::check_ledger());
        $this->assertSame(0, hold::erase_released());

        hold::release((int) $issue->id);
        $this->assertSame([], verifier::claims((int) $issue->id));
        $this->assertSame([], requests::details($DB->get_record(requests::TABLE, ['id' => $request->id])));
        $record = $DB->get_record(ledger::TABLE, ['id' => $issue->id]);
        $this->assertEquals([0, 0, null], [$record->userid, $record->eraseonrelease, $record->holdnote]);
        $this->assertSame([], verifier::check_ledger());

        $this->expectExceptionMessage(get_string('error:erased', 'tool_certledger'));
        hold::set((int) $issue->id);
    }

    /**
     * Without a request for erasure, everything stays after the release.
     */
    public function test_release(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $sink = $this->redirectEvents();
        hold::set($issue->id);
        hold::release($issue->id);
        $this->assertSame(
            [legal_hold_set::class, legal_hold_released::class],
            array_map(fn($event): string => $event::class, $sink->get_events())
        );
        $this->assertNotEmpty(verifier::claims($issue->id));
        $this->assertFalse(hold::covers((int) $issue->userid));

        // Someone who changes the column does not get far.
        $DB->set_field(ledger::TABLE, 'legalhold', 1, ['id' => $issue->id]);
        $this->assertCount(1, verifier::check_ledger());
    }

    /**
     * Neither twice, nor ended without a beginning.
     */
    public function test_wrong_order(): void {
        $this->preventResetByRollback();
        $issue = $this->generator->create_credential();
        try {
            hold::release($issue->id);
            $this->fail('Released without a hold');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:notheld', $e->errorcode);
        }
        hold::set($issue->id);
        $this->expectExceptionMessage(get_string('error:alreadyheld', 'tool_certledger'));
        hold::set($issue->id);
    }
}
