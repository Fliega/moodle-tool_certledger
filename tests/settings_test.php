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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * Pages and the capability that opens them.
     *
     * @return array[]
     */
    public static function page_provider(): array {
        return [
            'ledger' => ['ledger', 'viewledger'],
            'alerts' => ['alerts', 'viewalerts'],
            'templates' => ['templates', 'managetemplates'],
            'issue' => ['issue', 'issue'],
            'import' => ['import', 'issue'],
            'vault' => ['vault', 'reviewexternal'],
            'binder' => ['binder', 'exportbinder'],
            'payments' => ['payments', 'managepayments'],
            'prints' => ['prints', 'orderprints'],
            'tenants' => ['tenants', 'managetenants'],
            'connections' => ['connections', 'manageconnections'],
            'keys' => ['keys', 'managekeys'],
        ];
    }

    /**
     * Someone with one capability gets the pages for it and no other, and never the settings of the site.
     *
     * @dataProvider page_provider
     * @param string $page
     * @param string $capability
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('page_provider')]
    public function test_one_capability(string $page, string $capability): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $context = \core\context\system::instance();
        $open = fn(): array => array_values(array_filter(
            array_keys(self::page_provider()),
            fn(string $name): bool => (bool) admin_get_root(true, false)->locate("tool_certledger_{$name}")?->check_access()
        ));
        $this->assertSame([], $open());

        $roleid = $this->getDataGenerator()->create_role();
        assign_capability("tool/certledger:{$capability}", CAP_ALLOW, $roleid, $context);
        role_assign($roleid, $user->id, $context);
        $expected = array_keys(array_filter(self::page_provider(), fn(array $row): bool => $row[1] === $capability));
        $this->assertSame($expected, $open());
        $this->assertContains($page, $expected);
        $this->assertNull(admin_get_root(true, false)->locate('tool_certledger_settings'));
        $this->setAdminUser();
        admin_get_root(true, false);
    }
}
