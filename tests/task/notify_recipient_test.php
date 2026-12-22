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

use tool_certledger\local\ledger;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\notify_recipient::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\observer::class)]
/**
 * Tests for the messages.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\task\notify_recipient
 * @covers     \tool_certledger\observer
 */
final class notify_recipient_test extends \advanced_testcase {
    /**
     * Runs cron and returns the messages.
     *
     * @return \stdClass[]
     */
    private function messages(): array {
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(notify_recipient::class);
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * The recipient learns of the credential and of the revocation, but not of the internal note.
     */
    public function test_messages(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $issue = $generator->create_credential(['templateid' => $generator->create_template(['name' => 'Fire & <safety>'])]);
        [$message] = $this->messages();
        $this->assertSame('credentialissued', $message->eventtype);
        $this->assertEquals($issue->userid, $message->useridto);
        $this->assertStringContainsString('my.php', $message->contexturl);
        $this->assertStringContainsString('Fire &', $message->fullmessage);
        $this->assertStringContainsString('Fire &amp;', $message->fullmessagehtml);
        $this->assertStringContainsString('<a href=', $message->fullmessagehtml);

        ledger::revoke($issue->id, 'fraud', 'Secret note');
        [$message] = $this->messages();
        $this->assertSame('credentialrevoked', $message->eventtype);
        $this->assertStringContainsString(get_string('reason:fraud', 'tool_certledger'), $message->fullmessage);
        $this->assertStringNotContainsString('Secret note', $message->fullmessage . $message->fullmessagehtml);
    }

    /**
     * Two actions before cron runs lead to one message, erasure to none.
     */
    public function test_outdated(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        ledger::revoke($generator->create_credential()->id, 'error');
        $messages = $this->messages();
        $this->assertSame(['credentialrevoked'], array_column($messages, 'eventtype'));

        ledger::erase($generator->create_credential()->id);
        $this->assertSame([], $this->messages());
    }
}
