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

namespace tool_certledger\output;

use tool_certledger\local\ledger;
use tool_certledger\local\pin;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\verify_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\status_badge::class)]
/**
 * Tests for what the public sees.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\output\verify_page
 * @covers     \tool_certledger\output\status_badge
 */
final class verify_page_test extends \advanced_testcase {
    /**
     * Data of the page for a code.
     *
     * @param string $code
     * @param string|null $pin
     * @return array
     */
    private function export(string $code, ?string $pin = null): array {
        global $PAGE;
        return (new verify_page($code, $pin))->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * The internal note is not shown, and the name only if the site allows it.
     */
    public function test_result(): void {
        $this->resetAfterTest();
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        ledger::revoke($issue->id, 'fraud', 'Secret note');
        $data = $this->export($issue->code);
        $this->assertSame(get_string('reason:fraud', 'tool_certledger'), $data['result']['reason']);
        $this->assertNotEmpty($data['result']['recipient']);
        $this->assertStringNotContainsString('Secret note', json_encode($data));

        set_config('showname', 0, 'tool_certledger');
        $this->assertNull($this->export($issue->code)['result']['recipient']);
    }

    /**
     * With a PIN, the name appears only after it was entered.
     */
    public function test_pin(): void {
        $this->resetAfterTest();
        set_config('showname', pin::SHOWNAME_WITH_PIN, 'tool_certledger');
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        $pin = pin::get($issue);
        $name = fullname(\core_user::get_user($issue->userid));

        $data = $this->export($issue->code);
        $this->assertTrue($data['result']['askpin']);
        $this->assertNull($data['result']['pinproblem']);
        $this->assertStringNotContainsString($name, json_encode($data));

        $data = $this->export($issue->code, 'x');
        $this->assertSame(get_string('pinwrong', 'tool_certledger'), $data['result']['pinproblem']);
        $this->assertStringNotContainsString($name, json_encode($data));

        $data = $this->export($issue->code, $pin);
        $this->assertSame($name, $data['result']['recipient']);
        $this->assertFalse($data['result']['askpin']);

        ledger::erase((int) $issue->id);
        $this->assertSame(get_string('erased', 'tool_certledger'), $this->export($issue->code)['result']['recipient']);
    }

    /**
     * A changed record shows no details.
     */
    public function test_damaged(): void {
        global $DB;
        $this->resetAfterTest();
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        $DB->set_field(ledger::TABLE, 'timeexpires', 5, ['id' => $issue->id]);
        $this->assertSame(['damaged', 'status'], array_keys($this->export($issue->code)['result']));
    }

    /**
     * Nothing entered is not an error, an unknown code is.
     */
    public function test_not_found(): void {
        $this->assertFalse($this->export('')['notfound']);
        $this->assertTrue($this->export('abc')['notfound']);
    }
}
