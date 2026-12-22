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

namespace tool_certledger;

use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\api::class)]
/**
 * Tests for the functions for other plugins.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\api
 */
final class api_test extends \advanced_testcase {
    /**
     * Credential of a person from a template.
     */
    public function test_credential(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1800000000);
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['name' => 'Fire & smoke', 'validitydays' => 10]);
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $this->assertNull(api::credential($templateid, $userid));
        $this->assertFalse(api::is_certified($templateid, $userid));

        $issue = $generator->create_credential(['templateid' => $templateid, 'userid' => $userid]);
        $credential = api::credential($templateid, $userid);
        $this->assertTrue($credential['granted']);
        $this->assertSame(1800000000 + 10 * DAYSECS, $credential['timeexpires']);
        $this->assertStringContainsString($issue->code, $credential['verifyurl']);
        $this->assertTrue(api::is_certified($templateid, $userid));
        $this->assertNull(api::renewal_text($templateid, $userid));

        $clock->bump(10 * DAYSECS);
        $this->assertFalse(api::is_certified($templateid, $userid));
        $this->assertSame('Expired', api::credential($templateid, $userid)['status']['label']);

        $DB->set_field(ledger::TABLE, 'timeexpires', 1900000000, ['id' => $issue->id]);
        $this->assertSame(['status', 'granted'], array_keys(api::credential($templateid, $userid)));
    }

    /**
     * Templates and their courses.
     */
    public function test_template(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Extinguishers', 'enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $templateid = $generator->create_template(['name' => 'Fire & smoke', 'courses' => [$course->id]]);
        $this->assertSame([$templateid], array_keys(api::templates()));
        $this->assertSame('Fire & smoke', api::template($templateid)->name);
        $expected = [['id' => (int) $course->id, 'name' => 'Extinguishers', 'completed' => false]];
        $this->assertSame($expected, api::courses($templateid, (int) $user->id));

        template_manager::set_archived($templateid, true);
        $this->assertSame([], api::templates());
        $this->assertTrue(api::template($templateid)->archived);
        $this->assertNull(api::template(0));
        $this->assertStringContainsString('my.php', api::my_url()->out(false));
    }
}
