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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * Strangers see who holds the credential, but no number, name of an account or address.
     */
    public function test_strangers(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $user = $this->getDataGenerator()->create_user([
            'username' => 'lovelace.a',
            'email' => 'ada@example.com',
            'idnumber' => 'P-4711',
            'institution' => 'Plant 7',
        ]);
        $issue = $generator->create_credential(['userid' => $user->id]);
        \tool_certledger\local\lifecycle\hold::set((int) $issue->id, 'Case 17');
        $renderer = $PAGE->get_renderer('core');
        $html = fn(string $code): string => $renderer->render_from_template('tool_certledger/verify', $this->export($code));
        $this->assertStringContainsString(s(fullname($user)), $html($issue->code));
        foreach (['lovelace.a', 'ada@example.com', 'P-4711', 'Plant 7', 'Case 17', "id={$user->id}"] as $detail) {
            $this->assertStringNotContainsString($detail, $html($issue->code));
        }

        // Without the account, the credential can still be checked. An erasure also takes the name off the page.
        \tool_certledger\local\lifecycle\hold::release((int) $issue->id);
        delete_user($user);
        $this->assertSame(get_string('status:active', 'tool_certledger'), $this->export($issue->code)['result']['status']['label']);
        $userlist = new \core_privacy\local\request\approved_userlist(
            \core\context\system::instance(),
            'tool_certledger',
            [$user->id]
        );
        \tool_certledger\privacy\provider::delete_data_for_users($userlist);
        $this->assertStringNotContainsString(s(fullname($user)), $html($issue->code));
        $this->assertStringContainsString(get_string('erased', 'tool_certledger'), $html($issue->code));
        $this->assertSame('active', $DB->get_field(ledger::TABLE, 'status', ['id' => $issue->id]));
    }

    /**
     * Whoever tries out PINs for one credential does not lock the others, and learns nothing from the answer.
     */
    public function test_guessing(): void {
        $this->resetAfterTest();
        set_config('showname', pin::SHOWNAME_WITH_PIN, 'tool_certledger');
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        [$attacked, $other, $unopened] = [
            $generator->create_credential(),
            $generator->create_credential(),
            $generator->create_credential(),
        ];
        $pins = [pin::get($attacked), pin::get($other)];
        for ($i = 0; $i < pin::ATTEMPTS; $i++) {
            $this->export($attacked->code, 'wrong');
        }
        $result = $this->export($attacked->code, $pins[0])['result'];
        $this->assertNull($result['recipient']);
        $this->assertSame(get_string('pinpaused', 'tool_certledger', 15), $result['pinproblem']);
        $this->assertNotNull($this->export($other->code, $pins[1])['result']['recipient']);
        // A PIN that the holder has never looked at does not exist yet. That looks like a wrong one.
        $result = $this->export($unopened->code, '000000')['result'];
        $this->assertSame([null, get_string('pinwrong', 'tool_certledger')], [$result['recipient'], $result['pinproblem']]);
    }
}
