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

namespace tool_certledger;

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests for the pages in site administration.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class settings_test extends \advanced_testcase {
    /**
     * Managers find the pages they may use, but not the settings.
     */
    public function test_manager(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->setUser($generator->create_approver());
        $root = admin_get_root(true, false);
        $this->assertDebuggingNotCalled();
        foreach (['ledger', 'templates', 'issue', 'import', 'approvals', 'vault', 'credits', 'cards'] as $page) {
            $this->assertTrue($root->locate("tool_certledger_{$page}")?->check_access(), $page);
        }
        $this->assertFalse($root->locate('tool_certledger_keys')->check_access());
        $this->assertFalse($root->locate('tool_certledger_connections')->check_access());
        $this->assertNull($root->locate('tool_certledger_settings'));
        admin_get_root(true, false);
    }

    /**
     * Whoever assigns the capability for templates is warned that results of learners can be deleted.
     */
    public function test_template_risks(): void {
        $risks = (int) get_capability_info('tool/certledger:managetemplates')->riskbitmask;
        $this->assertSame(RISK_CONFIG | RISK_DATALOSS, $risks);
    }
}
