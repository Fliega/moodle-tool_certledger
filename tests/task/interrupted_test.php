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

namespace tool_certledger\task;

use tool_certledger\local\approval\requests;
use tool_certledger\local\integration\outbox;
use tool_certledger\local\ledger;
use tool_certledger\local\lifecycle\hold;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\issue_on_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\process_lifecycle::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\outbox::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\lifecycle\hold::class)]
/**
 * Tests for work that stops half way or is started twice.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\task\issue_on_completion
 * @covers     \tool_certledger\task\process_lifecycle
 * @covers     \tool_certledger\local\integration\outbox
 * @covers     \tool_certledger\local\lifecycle\hold
 */
final class interrupted_test extends \advanced_testcase {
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
     * Two tasks for one completed course, as after a restart of cron, issue one credential and ask for one approval.
     */
    public function test_completion_twice(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/completion/completion_completion.php');
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $templates = [
            $this->generator->create_template(['courses' => [$course->id]]),
            $this->generator->create_template(['courses' => [$course->id], 'stages' => [$this->generator->role('manager')]]),
        ];
        (new \completion_completion(['userid' => $user->id, 'course' => $course->id]))->mark_complete(time() - 1);
        $this->expectOutputRegex('/Issued credential.*waits for approval.*Nothing to issue.*Nothing to issue/s');
        foreach ([1, 2] as $run) {
            foreach ($templates as $templateid) {
                $task = new issue_on_completion();
                $task->set_custom_data(['templateid' => $templateid, 'userid' => (int) $user->id]);
                $task->execute();
            }
        }
        $this->assertSame(1, $DB->count_records(ledger::TABLE, ['userid' => $user->id]));
        $this->assertSame(1, $DB->count_records(requests::TABLE, ['userid' => $user->id]));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * If sending breaks off in the middle, the next run sends the rest and nothing twice.
     */
    public function test_messages_continue(): void {
        global $DB;
        $this->generator->create_connection();
        for ($i = 0; $i < 3; $i++) {
            $this->generator->create_credential();
        }
        $ids = [];
        $handler = function (\Psr\Http\Message\RequestInterface $request) use (&$ids) {
            if (count($ids) === 1 && !isset($ids['broken'])) {
                $ids['broken'] = $request->getHeaderLine('webhook-id');
                throw new \RuntimeException('Out of memory');
            }
            $ids[] = $request->getHeaderLine('webhook-id');
            return \GuzzleHttp\Promise\Create::promiseFor(new \GuzzleHttp\Psr7\Response(200));
        };
        \core\di::set(\core\http_client::class, new \core\http_client(['mock' => $handler]));
        try {
            outbox::send();
            $this->fail('Did not stop');
        } catch (\RuntimeException $e) {
            $this->assertSame('Out of memory', $e->getMessage());
        }
        $this->assertSame(1, $DB->count_records(outbox::TABLE, ['status' => 'delivered']));
        $this->assertSame(['sent' => 2, 'failed' => 0], outbox::send());
        $broken = $ids['broken'];
        unset($ids['broken']);
        $this->assertCount(3, array_unique($ids));
        $this->assertCount(3, $ids);
        // The message that was on its way has the same number again, so that the other side can recognise it.
        $this->assertContains($broken, $ids);
    }

    /**
     * An erasure that waited for the end of a legal hold is made up for, also if the release broke off before it.
     */
    public function test_erasure_continues(): void {
        global $DB;
        $first = $this->generator->create_credential();
        $second = $this->generator->create_credential();
        foreach ([$first, $second] as $issue) {
            hold::set((int) $issue->id, 'Case 17');
            ledger::erase((int) $issue->id);
        }
        hold::release((int) $first->id);
        // The state in which a release leaves a credential just before it is erased.
        $DB->set_field(ledger::TABLE, 'legalhold', 0, ['id' => $second->id]);
        $this->expectOutputRegex('/Erased after a legal hold: 1.*Erased after a legal hold: 0/s');
        (new process_lifecycle())->execute();
        (new process_lifecycle())->execute();
        foreach ([$first, $second] as $issue) {
            $this->assertSame([], verifier::claims((int) $issue->id));
            $this->assertEquals(0, $DB->get_field(ledger::TABLE, 'userid', ['id' => $issue->id]));
        }
    }
}
