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

namespace tool_certledger\local;

use tool_certledger\event\template_created;
use tool_certledger\event\template_updated;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\template_manager::class)]
/**
 * Tests for the templates.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\template_manager
 */
final class template_manager_test extends \advanced_testcase {
    /**
     * A change raises the version and is logged.
     */
    public function test_save(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEvents();
        $id = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_template();
        template_manager::save((object) ['id' => $id, 'name' => 'First aid', 'version' => 50, 'archived' => 1]);

        $template = $DB->get_record(template_manager::TABLE, ['id' => $id]);
        $this->assertSame('First aid', $template->name);
        $this->assertEquals(2, $template->version);
        $this->assertEquals(0, $template->archived);
        $this->assertSame(
            [template_created::class, template_updated::class],
            array_map(fn($event): string => $event::class, $sink->get_events())
        );
    }

    /**
     * Archived templates are not offered.
     */
    public function test_archive(): void {
        $this->resetAfterTest();
        $id = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_template();
        $this->assertSame([$id => 'Fire safety'], template_manager::menu());
        template_manager::set_archived($id, true);
        $this->assertSame([], template_manager::menu());
        template_manager::set_archived($id, false);
        $this->assertCount(1, template_manager::menu());
    }
}
