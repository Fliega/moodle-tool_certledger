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
use tool_certledger\local\signing\key_store;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\my_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\sharing::class)]
/**
 * Tests for the learner page.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\output\my_page
 * @covers     \tool_certledger\local\sharing
 */
final class my_page_test extends \advanced_testcase {
    /**
     * Credentials on the page of a user.
     *
     * @param int $userid
     * @return array
     */
    private function export(int $userid): array {
        global $PAGE;
        return (new my_page($userid))->export_for_template($PAGE->get_renderer('core'))['credentials'];
    }

    /**
     * People see only their own credentials and can share the valid ones.
     */
    public function test_own(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(make_timestamp(2026, 12, 22, 12));
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['name' => 'Fire & safety', 'validitydays' => 365]);
        $issue = $generator->create_credential(['templateid' => $templateid]);
        $generator->create_credential();

        $cards = $this->export((int) $issue->userid);
        $this->assertCount(1, $cards);
        $this->assertTrue($cards[0]['share']);
        parse_str(parse_url($cards[0]['linkedinurl'], PHP_URL_QUERY), $params);
        $this->assertSame('Fire & safety', $params['name']);
        $this->assertSame(['2026', '12'], [$params['issueYear'], $params['issueMonth']]);
        $this->assertSame(['2027', '12'], [$params['expirationYear'], $params['expirationMonth']]);
        $this->assertSame($cards[0]['verifyurl'], $params['certUrl']);

        ledger::revoke($issue->id, 'error', 'Secret note');
        $cards = $this->export((int) $issue->userid);
        $this->assertFalse($cards[0]['share']);
        $this->assertNull($cards[0]['linkedinurl']);
        $this->assertSame(get_string('reason:error', 'tool_certledger'), $cards[0]['reason']);
        $this->assertStringNotContainsString('Secret note', json_encode($cards));
    }

    /**
     * Requests and external credentials are listed, without the notes of approvers.
     */
    public function test_requests_and_external(): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $user = $this->getDataGenerator()->create_user();
        $request = $generator->create_request(['userid' => $user->id]);
        $this->setUser($user);
        $external = $generator->create_external(['userid' => $user->id]);
        $generator->create_external();
        $page = new my_page((int) $user->id);
        $data = $page->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame([get_string('status:pending', 'tool_certledger')], [$data['requests'][0]['status']['label']]);
        $this->assertTrue($data['canaddexternal']);
        $this->assertCount(1, $data['external']);
        $this->assertTrue($data['external'][0]['candelete']);

        $this->setUser($generator->create_approver());
        \tool_certledger\local\approval\requests::sign((int) $request->id, 1, 1, 'rejected', 'Secret note');
        \tool_certledger\local\vault::review((int) $external->id, 'accepted');
        $data = $page->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(get_string('status:rejected', 'tool_certledger'), $data['requests'][0]['status']['label']);
        $this->assertFalse($data['external'][0]['candelete']);
        $this->assertStringNotContainsString('Secret note', json_encode($data));
    }

    /**
     * The PIN is there if the site uses it, signed files if the site has keys.
     */
    public function test_pin_and_signed_files(): void {
        $this->resetAfterTest();
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        $card = $this->export((int) $issue->userid)[0];
        $this->assertNull($card['pin']);
        $this->assertFalse($card['signed']);

        set_config('showname', pin::SHOWNAME_WITH_PIN, 'tool_certledger');
        key_store::replace();
        $card = $this->export((int) $issue->userid)[0];
        $this->assertSame('ok', pin::check((int) $issue->id, $card['pin']));
        $this->assertTrue($card['signed']);
    }

    /**
     * The settings turn sharing off, and a changed record cannot be shared.
     */
    public function test_not_shared(): void {
        global $DB;
        $this->resetAfterTest();
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        set_config('linkedin', 0, 'tool_certledger');
        $this->assertNull($this->export((int) $issue->userid)[0]['linkedinurl']);
        $this->assertTrue($this->export((int) $issue->userid)[0]['share']);

        set_config('publicverify', 0, 'tool_certledger');
        $this->assertFalse($this->export((int) $issue->userid)[0]['share']);
        $this->assertNull($this->export((int) $issue->userid)[0]['verifyurl']);

        $DB->set_field(ledger::TABLE, 'timeexpires', 5, ['id' => $issue->id]);
        $this->assertTrue($this->export((int) $issue->userid)[0]['damaged']);
    }
}
