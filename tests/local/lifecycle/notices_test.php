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

use tool_certledger\local\ledger;
use tool_certledger\task\notify_recipient;
use tool_certledger\task\process_lifecycle;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\lifecycle\notices::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\notify_recipient::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\process_lifecycle::class)]
/**
 * Tests for the messages around the expiry.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\lifecycle\notices
 * @covers     \tool_certledger\task\notify_recipient
 * @covers     \tool_certledger\task\process_lifecycle
 */
final class notices_test extends \advanced_testcase {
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
     * Runs cron and returns subjects of the messages.
     *
     * @return string[]
     */
    private function run_cron(): array {
        $this->expectOutputRegex('/.*/');
        (new process_lifecycle())->execute();
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(notify_recipient::class);
        $messages = $sink->get_messages();
        $sink->close();
        return array_column($messages, 'subject');
    }

    /**
     * Subject of a message.
     *
     * @param string $action
     * @return string
     */
    private function subject(string $action): string {
        return get_string("message:{$action}subject", 'tool_certledger', ['credential' => 'Fire safety']);
    }

    /**
     * One message per stage, none twice.
     */
    public function test_stages(): void {
        $clock = $this->mock_clock_with_frozen();
        $templateid = $this->generator->create_template(['validitydays' => 365, 'gracedays' => 10]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame([$this->subject('issued')], $this->run_cron());

        $steps = [
            304 => null, 305 => 'expiring', 334 => null, 335 => 'expiring', 358 => 'expiring', 365 => 'grace', 375 => 'expired',
        ];
        $day = 0;
        foreach ($steps as $next => $action) {
            $clock->bump(($next - $day) * DAYSECS);
            $day = $next;
            $this->assertSame($action ? [$this->subject($action)] : [], $this->run_cron(), "Day {$day}");
            $this->assertSame([], $this->run_cron(), "Day {$day} again");
        }
        $this->assertSame('expired', ledger::status($issue));
    }

    /**
     * Only the message that fits now is sent, even if cron did not run for weeks.
     */
    public function test_late(): void {
        $clock = $this->mock_clock_with_frozen();
        $templateid = $this->generator->create_template(['validitydays' => 100]);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->run_cron();
        $clock->bump(95 * DAYSECS);
        $this->assertCount(1, $this->run_cron());
        // Nobody wants to hear of something that is long past.
        $clock->bump(40 * DAYSECS);
        $this->assertSame([], $this->run_cron());
    }

    /**
     * A credential for ten days leads to the message for seven days only.
     */
    public function test_short(): void {
        $clock = $this->mock_clock_with_frozen();
        $templateid = $this->generator->create_template(['validitydays' => 10]);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame([$this->subject('issued')], $this->run_cron());
        $clock->bump(3 * DAYSECS);
        $this->assertSame([$this->subject('expiring')], $this->run_cron());
    }

    /**
     * Revoked, replaced and permanent credentials and suspended people are left out.
     */
    public function test_nothing_to_say(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $templateid = $this->generator->create_template(['validitydays' => 100, 'renewaldays' => 50]);
        ledger::revoke($this->generator->create_credential(['templateid' => $templateid])->id, 'error');
        $suspended = $this->generator->create_credential(['templateid' => $templateid]);
        $this->run_cron();
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->userid]);
        $replaced = $this->generator->create_credential(['templateid' => $templateid]);
        $this->generator->create_credential();
        $clock->bump(51 * DAYSECS);
        $this->generator->create_credential(['templateid' => $templateid, 'userid' => $replaced->userid]);
        // The old one has 10 days left, the new one 61.
        $clock->bump(39 * DAYSECS);
        $this->run_cron();
        $this->assertSame(0, $DB->count_records(notices::TABLE));
    }

    /**
     * The setting is read with or without spaces, and can be empty.
     */
    public function test_days(): void {
        $this->assertSame([7, 30, 60], notices::days());
        set_config('expirynotices', '14,1, 14', 'tool_certledger');
        $this->assertSame([1, 14], notices::days());
        set_config('expirynotices', '', 'tool_certledger');
        $this->assertSame([], notices::days());
    }
}
