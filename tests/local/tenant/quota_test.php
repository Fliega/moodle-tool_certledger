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

namespace tool_certledger\local\tenant;

use tool_certledger\event\quota_changed;
use tool_certledger\local\approval\requests;
use tool_certledger\local\chain;
use tool_certledger\local\completion_rule;
use tool_certledger\local\csv_importer;
use tool_certledger\local\issuing;
use tool_certledger\local\ledger;
use tool_certledger\local\verifier;
use tool_certledger\output\import_result;
use tool_certledger\output\quota_page;
use tool_certledger\task\issue_on_completion;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\tenant\quota::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\tenant\quota_exception::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\quota_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\issue_on_completion::class)]
/**
 * Tests for prepaid credentials.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\tenant\quota
 * @covers     \tool_certledger\local\tenant\quota_exception
 * @covers     \tool_certledger\output\quota_page
 * @covers     \tool_certledger\task\issue_on_completion
 */
final class quota_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without tenants.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * What is left for a tenant.
     *
     * @param int $tenantid
     * @return int
     */
    private function balance(int $tenantid): int {
        global $DB;
        return (int) $DB->get_field(tenants::TABLE, 'balance', ['id' => $tenantid]);
    }

    /**
     * Each credential uses up one, and none is issued after the last.
     */
    public function test_charge(): void {
        global $DB;
        $this->preventResetByRollback();
        $tenantid = $this->generator->create_tenant(['quota' => 2]);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $this->assertSame(2, quota::left($templateid));

        $first = $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame($tenantid, json_decode(chain::head()->details)->charged);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame(0, quota::left($templateid));

        $entries = $DB->count_records(chain::TABLE);
        try {
            $this->generator->create_credential(['templateid' => $templateid]);
            $this->fail('Issued without quota');
        } catch (quota_exception $e) {
            $this->assertSame('error:quota', $e->errorcode);
        }
        $this->assertSame(2, $DB->count_records(ledger::TABLE));
        $this->assertSame($entries, $DB->count_records(chain::TABLE));

        // A revocation gives nothing back.
        ledger::revoke((int) $first->id, 'error');
        $this->assertSame(0, $this->balance($tenantid));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * A credential that cannot be issued for another reason costs nothing.
     */
    public function test_charge_only_if_issued(): void {
        $tenantid = $this->generator->create_tenant(['quota' => 5]);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $user = $this->getDataGenerator()->create_user();
        $record = ['templateid' => $templateid, 'userid' => $user->id];
        $this->generator->create_credential($record);
        try {
            $this->generator->create_credential($record);
            $this->fail('Issued twice');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:alreadyissued', $e->errorcode);
        }
        $this->assertSame(4, $this->balance($tenantid));
    }

    /**
     * The site itself and tenants without a limit can issue any number.
     */
    public function test_unlimited(): void {
        $tenantid = $this->generator->create_tenant();
        foreach ([0, $tenantid] as $issuer) {
            $templateid = $this->generator->create_template(['tenantid' => $issuer]);
            $this->assertNull(quota::left($templateid));
            $this->generator->create_credential(['templateid' => $templateid]);
            $this->assertObjectNotHasProperty('charged', json_decode(chain::head()->details));
        }
        $this->assertSame(0, $this->balance($tenantid));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Credentials can be added and taken away, but not more than there are.
     */
    public function test_change(): void {
        global $DB, $PAGE;
        $this->preventResetByRollback();
        $this->setAdminUser();
        $tenantid = $this->generator->create_tenant();
        $other = $this->generator->create_tenant(['quota' => 3]);
        $sink = $this->redirectEvents();
        quota::change($tenantid, true, 10, 'Invoice "17"');
        quota::change($tenantid, true, -4);
        $this->assertSame(6, $this->balance($tenantid));
        $this->assertCount(2, array_filter($sink->get_events(), fn($event): bool => $event instanceof quota_changed));

        // Nothing changes, so nothing is recorded.
        $entries = $DB->count_records(chain::TABLE);
        quota::change($tenantid, true, 0);
        $this->assertSame($entries, $DB->count_records(chain::TABLE));

        try {
            quota::change($tenantid, true, -7);
            $this->fail('More taken away than there was');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:quotanegative', $e->errorcode);
        }
        quota::change($tenantid, false, 0);
        $this->assertSame([], verifier::check_ledger());

        $tenant = $DB->get_record(tenants::TABLE, ['id' => $tenantid]);
        $data = (new quota_page($tenant))->export_for_template($PAGE->get_renderer('core'));
        $this->assertFalse($data['limited']);
        $this->assertSame(['+0', '-4', '+10'], array_column($data['changes'], 'change'));
        $this->assertSame('Invoice "17"', $data['changes'][2]['reference']);
        $this->assertSame('Admin User', $data['changes'][2]['actor']);
        $this->assertCount(1, quota::history($other, 10));
    }

    /**
     * Changes in the database are noticed.
     */
    public function test_check(): void {
        global $DB;
        $tenantid = $this->generator->create_tenant(['quota' => 5]);
        $this->generator->create_credential(['templateid' => $this->generator->create_template(['tenantid' => $tenantid])]);
        $this->assertSame([], quota::check());
        $DB->set_field(tenants::TABLE, 'balance', 500, ['id' => $tenantid]);
        $this->assertCount(1, verifier::check_ledger());
        $DB->set_field(tenants::TABLE, 'balance', 4, ['id' => $tenantid]);
        $DB->set_field(tenants::TABLE, 'limited', 0, ['id' => $tenantid]);
        $this->assertCount(1, verifier::check_ledger());
        $DB->delete_records(tenants::TABLE, ['id' => $tenantid]);
        $this->assertStringContainsString('deleted', implode(' ', quota::check()));
    }

    /**
     * With approval, the last approval needs the quota. Without it, the request keeps waiting.
     */
    public function test_approval(): void {
        global $DB;
        $this->preventResetByRollback();
        $tenantid = $this->generator->create_tenant(['quota' => 0]);
        $templateid = $this->generator->create_template([
            'tenantid' => $tenantid,
            'stages' => [$this->generator->role('manager')],
        ]);
        $this->assertNull(quota::left($templateid));
        $request = $this->generator->create_request(['templateid' => $templateid]);
        $this->setUser($this->generator->create_approver());
        try {
            requests::sign((int) $request->id, 1, 1, 'approved');
            $this->fail('Issued without quota');
        } catch (quota_exception $e) {
            $this->assertSame('pending', $DB->get_field(requests::TABLE, 'status', ['id' => $request->id]));
            $this->assertSame(0, $DB->count_records(requests::SIGNOFFS));
        }
        quota::change($tenantid, true, 1);
        $this->assertNotNull(requests::sign((int) $request->id, 1, 1, 'approved'));
        $this->assertSame(0, $this->balance($tenantid));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * A credential earned by completing a course waits for the quota instead of getting lost.
     */
    public function test_completion_waits(): void {
        global $DB;
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $tenantid = $this->generator->create_tenant(['quota' => 0]);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid, 'courses' => [$course->id]]);
        $DB->insert_record('course_completions', (object) [
            'userid' => $user->id,
            'course' => $course->id,
            'timecompleted' => $clock->time(),
        ]);

        $task = new issue_on_completion();
        $task->set_custom_data(['templateid' => $templateid, 'userid' => (int) $user->id]);
        $this->expectOutputRegex('/quota of the tenant is used up.*Issued credential/s');
        $task->execute();
        $this->assertSame(0, $DB->count_records(ledger::TABLE));
        $waiting = \core\task\manager::get_adhoc_tasks(issue_on_completion::class);
        $this->assertCount(1, $waiting);
        $again = reset($waiting);
        $this->assertEquals($clock->time() + issue_on_completion::QUOTA_DELAY, $again->get_next_run_time());
        $this->assertEquals($task->get_custom_data(), $again->get_custom_data());

        quota::change($tenantid, true, 1);
        $again->execute();
        $this->assertSame(1, $DB->count_records(ledger::TABLE, ['userid' => $user->id]));
    }

    /**
     * A file issues as many as there are and reports the rest. The preview says so.
     */
    public function test_import(): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/csvlib.class.php');
        $this->setAdminUser();
        $tenantid = $this->generator->create_tenant(['quota' => 1]);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $this->getDataGenerator()->create_user(['username' => 'ada']);
        $this->getDataGenerator()->create_user(['username' => 'bob']);
        $reader = new \csv_import_reader(\csv_import_reader::get_new_iid(csv_importer::TYPE), csv_importer::TYPE);
        $reader->load_csv_content("username\nada\nbob\n", 'UTF-8', 'comma');
        $importer = new csv_importer($reader, $templateid);

        $page = new import_result($importer->check(), 'Fire safety', 5, $templateid, false, quota::left($templateid));
        $this->assertNotNull($page->export_for_template($PAGE->get_renderer('core'))['quotawarning']);
        $result = $importer->run();
        $this->assertSame(1, $result['count']);
        $this->assertSame([3], array_column($result['problems'], 'row'));
        $this->assertSame([], verifier::check_ledger());
    }
}
