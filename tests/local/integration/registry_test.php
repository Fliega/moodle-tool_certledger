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

namespace tool_certledger\local\integration;

use tool_certledger\event\report_sent;
use tool_certledger\local\ledger;
use tool_certledger\task\send_reports;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\credits\report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\send_reports::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\report_sent::class)]
/**
 * Tests for files that are sent to regulators.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\integration\registry
 * @covers     \tool_certledger\local\credits\report
 * @covers     \tool_certledger\task\send_reports
 * @covers     \tool_certledger\event\report_sent
 */
final class registry_test extends \advanced_testcase {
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
     * Runs the task.
     */
    private function run_task(): void {
        $this->expectOutputRegex('/.*/');
        (new send_reports())->execute();
    }

    /**
     * Rows of a file.
     *
     * @param string $content
     * @return array[]
     */
    private function parse(string $content): array {
        $lines = array_map(
            fn(string $line): array => str_getcsv($line, ',', '"', ''),
            explode("\n", trim(preg_replace('/^\xef\xbb\xbf/', '', $content)))
        );
        $columns = array_shift($lines);
        return array_map(fn(array $line): array => array_combine($columns, $line), $lines);
    }

    /**
     * Each file has what has changed since the last one, and nothing is sent without a change.
     */
    public function test_upload(): void {
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace', 'idnumber' => 'P-1']);
        $old = $this->generator->create_credential();
        $this->generator->create_connection(['way' => 'upload']);
        $requests = $this->generator->answer_requests();
        $this->run_task();
        $this->assertCount(0, $requests);

        $issue = $this->generator->create_credential(['userid' => $user->id]);
        $sink = $this->redirectEvents();
        $this->run_task();
        $this->run_task();
        $this->assertCount(1, $requests);
        $this->assertStringStartsWith('text/csv', $requests[0]->getHeaderLine('Content-Type'));
        $this->assertNotEmpty($requests[0]->getHeaderLine('webhook-signature'));
        $rows = $this->parse((string) $requests[0]->getBody());
        $this->assertCount(1, $rows);
        $this->assertSame('Ada Lovelace', $rows[0]['recipient']);
        $this->assertSame(['P-1', 'active', $issue->code], [$rows[0]['idnumber'], $rows[0]['status'], $rows[0]['code']]);
        $events = array_values(array_filter($sink->get_events(), fn($event): bool => $event instanceof report_sent));
        $this->assertCount(1, $events);
        $this->assertSame(1, $events[0]->other['count']);
        $this->assertStringContainsString('1 credentials', $events[0]->get_description());

        ledger::revoke($old->id, 'error');
        ledger::erase($issue->id);
        $this->run_task();
        $rows = array_column($this->parse((string) $requests[1]->getBody()), null, 'code');
        $this->assertSame('revoked', $rows[$old->code]['status']);
        $this->assertSame(['', ''], [$rows[$issue->code]['recipient'], $rows[$issue->code]['idnumber']]);
    }

    /**
     * A new connection can start with older credentials, and can be limited to one issuer.
     */
    public function test_backlog(): void {
        $tenantid = $this->generator->create_tenant();
        $this->generator->create_credential();
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $this->generator->create_connection(['way' => 'upload', 'backlog' => 1]);
        $this->generator->create_connection(['way' => 'upload', 'backlog' => 1, 'tenantid' => $tenantid]);
        $requests = $this->generator->answer_requests();
        $this->run_task();
        $this->assertCount(2, $this->parse((string) $requests[0]->getBody()));
        $this->assertSame([$issue->code], array_column($this->parse((string) $requests[1]->getBody()), 'code'));
    }

    /**
     * After a failure, the task fails, and the next file has the same credentials and the new ones.
     */
    public function test_failure(): void {
        global $DB;
        $this->generator->create_connection(['way' => 'upload']);
        $this->generator->create_credential();
        $requests = $this->generator->answer_requests([503]);
        try {
            $this->run_task();
            $this->fail('No exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reports', $e->errorcode);
        }
        $this->assertStringContainsString('503', $DB->get_field(connections::TABLE, 'lasterror', []));
        $this->generator->create_credential();
        $this->run_task();
        $this->assertCount(2, $this->parse((string) $requests[1]->getBody()));
        $this->assertNull($DB->get_field(connections::TABLE, 'lasterror', []));
    }

    /**
     * A program gets the file on its input, and its error is noted.
     */
    public function test_program(): void {
        global $DB;
        $directory = make_request_directory();
        $program = "{$directory}/send.sh";
        file_put_contents($program, "#!/bin/sh\ncat > '{$directory}/'\"$1-$2\"\n");
        chmod($program, 0700);
        set_config('exportcommand', $program, 'tool_certledger');
        $connection = $this->generator->create_connection(['way' => 'program', 'url' => null]);
        $this->generator->create_credential();
        $this->run_task();
        $files = glob("{$directory}/{$connection->id}-credentials-*.csv");
        $this->assertCount(1, $files);
        $this->assertCount(1, $this->parse(file_get_contents($files[0])));

        $this->generator->create_credential();
        file_put_contents($program, "#!/bin/sh\necho 'No route to host' >&2\nexit 1\n");
        $this->assertSame([-1], array_values(registry::send_all()));
        $this->assertStringContainsString('No route to host', $DB->get_field(connections::TABLE, 'lasterror', []));
        set_config('exportcommand', '', 'tool_certledger');
        $this->assertSame([-1], array_values(registry::send_all()));
    }
}
