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
use tool_certledger\local\chain;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\external\issue_credential::class)]
/**
 * Tests for the web service.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\external\issue_credential
 */
final class issue_credential_test extends \advanced_testcase {
    /**
     * Issues a credential to a person known by their ID number.
     */
    public function test_execute(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user(['idnumber' => 'P-1']);
        $templateid = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_template();
        $result = issue_credential::execute($templateid, 'idnumber', 'P-1');
        $result = external_api::clean_returnvalue(issue_credential::execute_returns(), $result);

        $issue = verifier::find($result['code']);
        $this->assertEquals($user->id, $issue->userid);
        $this->assertStringContainsString($result['code'], $result['verifyurl']);
        $this->assertSame(0, $result['timeexpires']);
        $this->assertSame('webservice', json_decode(chain::head()->details)->source);

        $this->expectExceptionMessage(get_string('error:alreadyissued', 'tool_certledger'));
        issue_credential::execute($templateid, 'idnumber', 'P-1');
    }

    /**
     * A template with approval gives a request instead of a credential.
     */
    public function test_approval(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->getDataGenerator()->create_user(['idnumber' => 'P-1']);
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['stages' => [$generator->role('manager')]]);
        $result = issue_credential::execute($templateid, 'idnumber', 'P-1', 'S-1');
        $result = external_api::clean_returnvalue(issue_credential::execute_returns(), $result);
        $this->assertSame([0, '', ''], [$result['id'], $result['code'], $result['verifyurl']]);
        $this->assertTrue($DB->record_exists('tool_certledger_requests', ['id' => $result['requestid']]));
    }

    /**
     * Not everybody may issue.
     */
    public function test_capability(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        issue_credential::execute(1, 'username', 'admin');
    }

    /**
     * Unknown templates and fields are refused.
     */
    public function test_parameters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $templateid = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_template();
        foreach ([[$templateid, 'password'], [999999, 'username']] as [$id, $field]) {
            try {
                issue_credential::execute($id, $field, 'admin');
                $this->fail('Accepted ' . $field);
            } catch (\invalid_parameter_exception $e) {
                $this->assertSame('invalidparameter', $e->errorcode);
            }
        }
    }
}
