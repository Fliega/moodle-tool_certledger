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

namespace tool_certledger\task;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\remind_approvers::class)]
/**
 * Tests for the daily message to approvers and reviewers.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\task\remind_approvers
 */
final class remind_approvers_test extends \advanced_testcase {
    /**
     * Runs the task and returns the messages.
     *
     * @return \stdClass[] By recipient
     */
    private function messages(): array {
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/Messages sent/');
        (new remind_approvers())->execute();
        $messages = $sink->get_messages();
        $sink->close();
        return array_column($messages, null, 'useridto');
    }

    /**
     * Everybody gets one message about what they can do themselves.
     */
    public function test_execute(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame([], $this->messages());

        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $manager = $generator->create_approver();
        $suspended = $generator->create_approver();
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->id]);
        $teacher = $generator->create_approver('teacher');
        $generator->create_request();
        $generator->create_request(['userid' => $manager->id]);
        $generator->create_external();
        $templateid = $generator->create_template(['stages' => [$generator->role('teacher')]]);
        $generator->create_request(['templateid' => $templateid]);

        $messages = $this->messages();
        $this->assertEqualsCanonicalizing([$manager->id, $teacher->id], array_keys($messages));
        $this->assertStringContainsString('approval: 1', $messages[$manager->id]->fullmessage);
        $this->assertStringContainsString('review: 1', $messages[$manager->id]->fullmessage);
        $this->assertStringNotContainsString('review', $messages[$teacher->id]->fullmessage);
    }
}
