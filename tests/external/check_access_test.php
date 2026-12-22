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

namespace tool_certledger\external;

use core_external\external_api;
use tool_certledger\local\ledger;
use tool_certledger\local\sharing;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\external\check_credential::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\external\check_person::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\external\standing_result::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\standing::class)]
/**
 * Tests for the web services for access control.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\external\check_credential
 * @covers     \tool_certledger\external\check_person
 * @covers     \tool_certledger\external\standing_result
 * @covers     \tool_certledger\local\integration\standing
 */
final class check_access_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without connections.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Checks a credential as a gate.
     *
     * @param string $code
     * @return array
     */
    private function check_credential(string $code): array {
        return external_api::clean_returnvalue(check_credential::execute_returns(), check_credential::execute($code));
    }

    /**
     * Checks a person as a gate.
     *
     * @param int $templateid
     * @param string $idnumber
     * @return array
     */
    private function check_person(int $templateid, string $idnumber): array {
        $result = check_person::execute($templateid, 'idnumber', $idnumber);
        return external_api::clean_returnvalue(check_person::execute_returns(), $result);
    }

    /**
     * A credential counts until the grace period ends.
     */
    public function test_credential(): void {
        global $DB;
        $this->setAdminUser();
        $clock = $this->mock_clock_with_frozen(1800000000);
        $templateid = $this->generator->create_template(['validitydays' => 10, 'gracedays' => 5]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $expected = [
            'granted' => true,
            'status' => 'active',
            'code' => $issue->code,
            'templateid' => $templateid,
            'validuntil' => 1800000000 + 15 * DAYSECS,
        ];
        $this->assertSame($expected, $this->check_credential($issue->code));
        $this->assertSame($expected, $this->check_credential(sharing::public_url($issue->code, 0)->out(false)));

        $clock->bump(10 * DAYSECS);
        $this->assertSame(['status' => 'grace'] + $expected, ['status' => 'grace'] + $this->check_credential($issue->code));
        $this->assertSame('grace', $this->check_credential($issue->code)['status']);
        $clock->bump(5 * DAYSECS);
        $result = $this->check_credential($issue->code);
        $this->assertSame([false, 'expired', 0], [$result['granted'], $result['status'], $result['validuntil']]);

        // Someone extends the credential in the database.
        $DB->set_field(ledger::TABLE, 'timeexpires', 1900000000, ['id' => $issue->id]);
        $result = $this->check_credential($issue->code);
        $this->assertSame([false, 'damaged'], [$result['granted'], $result['status']]);

        foreach (['', 'abc', str_repeat('0', 32)] as $code) {
            $result = $this->check_credential($code);
            $this->assertSame([false, 'none', ''], [$result['granted'], $result['status'], $result['code']]);
        }
    }

    /**
     * For a person, any credential from the template that counts is enough.
     */
    public function test_person(): void {
        global $DB;
        $this->setAdminUser();
        $clock = $this->mock_clock_with_frozen(1800000000);
        $user = $this->getDataGenerator()->create_user(['idnumber' => 'P-1']);
        $templateid = $this->generator->create_template(['validitydays' => 10, 'renewaldays' => 5]);
        $this->assertSame('none', $this->check_person($templateid, 'P-1')['status']);
        $old = $this->generator->create_credential(['templateid' => $templateid, 'userid' => $user->id]);
        $clock->bump(6 * DAYSECS);
        $new = $this->generator->create_credential(['templateid' => $templateid, 'userid' => $user->id]);
        $this->assertSame($new->code, $this->check_person($templateid, 'P-1')['code']);
        ledger::revoke($new->id, 'error');
        $this->assertSame($old->code, $this->check_person($templateid, 'P-1')['code']);
        $clock->bump(5 * DAYSECS);
        $result = $this->check_person($templateid, 'P-1');
        $this->assertSame([false, 'revoked', $new->code], [$result['granted'], $result['status'], $result['code']]);

        $other = $this->generator->create_template();
        $this->generator->create_credential(['templateid' => $other, 'userid' => $user->id]);
        $this->assertTrue($this->check_person($other, 'P-1')['granted']);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assertSame('none', $this->check_person($other, 'P-1')['status']);
        $this->assertSame('none', $this->check_person($other, 'P-2')['status']);
    }

    /**
     * Mistakes in the setup are errors, not people without a credential.
     */
    public function test_parameters(): void {
        $this->setAdminUser();
        $templateid = $this->generator->create_template();
        foreach ([[$templateid, 'password'], [999999, 'username']] as [$id, $field]) {
            try {
                check_person::execute($id, $field, 'admin');
                $this->fail('Accepted ' . $field);
            } catch (\invalid_parameter_exception $e) {
                $this->assertSame('invalidparameter', $e->errorcode);
            }
        }
        $this->getDataGenerator()->create_user(['idnumber' => 'P-1']);
        $this->getDataGenerator()->create_user(['idnumber' => 'P-1']);
        $this->expectExceptionMessage(get_string('error:userambiguous', 'tool_certledger'));
        check_person::execute($templateid, 'idnumber', 'P-1');
    }

    /**
     * The account of a gate needs only one capability.
     */
    public function test_capability(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $templateid = $this->generator->create_template();
        foreach ([fn() => check_credential::execute('abc'), fn() => check_person::execute($templateid, 'idnumber', '1')] as $call) {
            try {
                $call();
                $this->fail('Allowed');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('tool/certledger:checkaccess', CAP_ALLOW, $roleid, \core\context\system::instance());
        role_assign($roleid, $user->id, \core\context\system::instance());
        $this->assertSame('none', $this->check_credential('abc')['status']);
    }
}
