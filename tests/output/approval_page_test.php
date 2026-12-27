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

namespace tool_certledger\output;

use tool_certledger\local\approval\progress;
use tool_certledger\local\approval\requests;
use tool_certledger\local\template_manager;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\approval_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\approvals_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\vault_page::class)]
/**
 * Tests for the pages of approvers and reviewers.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\output\approval_page
 * @covers     \tool_certledger\output\approvals_page
 * @covers     \tool_certledger\output\vault_page
 */
final class approval_page_test extends \advanced_testcase {
    /**
     * Lists and details follow the request from the first stage to erasure.
     */
    public function test_pages(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $output = $PAGE->get_renderer('core');
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $roles = [$generator->role('manager'), $generator->role('teacher')];
        $templateid = $generator->create_template(['name' => 'Fire & safety', 'stages' => $roles]);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $request = $generator->create_request(['templateid' => $templateid, 'userid' => $user->id]);
        $manager = $generator->create_approver();
        $this->setUser($manager);

        $list = (new approvals_page((int) $manager->id, false, true))->export_for_template($output);
        $this->assertSame('Fire & safety', $list['requests'][0]['name']);
        $this->assertSame("{$request->id}-1-1", $list['requests'][0]['value']);
        $this->assertTrue($list['canselect']);

        requests::sign((int) $request->id, 1, 1, 'approved');
        $list = (new approvals_page((int) $manager->id, false, false))->export_for_template($output);
        $this->assertFalse($list['hasrequests']);
        $page = (new approval_page($request, progress::of($request)))->export_for_template($output);
        $this->assertSame('Ada Lovelace', $page['recipient']);
        $this->assertSame([true, false], array_column($page['stages'], 'done'));
        $this->assertSame([false, true], array_column($page['stages'], 'current'));
        $this->assertFalse($page['decisions'][0]['outdated']);
        $this->assertTrue($page['stuck']);
        $generator->create_approver('teacher');
        $page = (new approval_page($request, progress::of($request)))->export_for_template($output);
        $this->assertFalse($page['stuck']);

        template_manager::save((object) ['id' => $templateid, 'name' => 'Changed']);
        $page = (new approval_page($request, progress::of($request)))->export_for_template($output);
        $this->assertTrue($page['decisions'][0]['outdated']);

        requests::erase((int) $request->id);
        $request = $DB->get_record(requests::TABLE, ['id' => $request->id]);
        $list = (new approvals_page((int) $manager->id, true, true))->export_for_template($output);
        $this->assertSame(get_string('erased', 'tool_certledger'), $list['requests'][0]['recipient']);
        $this->assertNull($list['requests'][0]['stage']);
        $page = (new approval_page($request, progress::of($request)))->export_for_template($output);
        $this->assertSame([], $page['stages']);
    }

    /**
     * What waits comes first, and nobody is offered to review their own.
     */
    public function test_vault(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $waiting = $generator->create_external();
        $generator->create_external(['userid' => get_admin()->id, 'name' => 'Own']);
        $reviewed = $generator->create_external(['name' => 'Reviewed']);
        \tool_certledger\local\vault::review((int) $reviewed->id, 'accepted');
        $rows = (new vault_page(0))->export_for_template($PAGE->get_renderer('core'))['credentials'];
        $this->assertSame(['Own', 'Crane licence', 'Reviewed'], array_column($rows, 'name'));
        $this->assertSame([false, true, false], array_map('boolval', array_column($rows, 'reviewurl')));
        $this->assertStringContainsString("id={$waiting->id}", $rows[1]['reviewurl']);
        $this->assertStringContainsString('certificate.pdf', $rows[1]['fileurl']);
    }
}
