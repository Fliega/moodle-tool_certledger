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

use tool_certledger\event\binder_exported;
use tool_certledger\form\binder_form;
use tool_certledger\local\approval\requests;

#[\PHPUnit\Framework\Attributes\CoversClass(binder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(binder_exported::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(binder_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(credits\report::class)]
/**
 * Tests for the binder for auditors.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\binder
 * @covers     \tool_certledger\event\binder_exported
 * @covers     \tool_certledger\form\binder_form
 * @covers     \tool_certledger\local\credits\report
 */
final class binder_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /** @var \frozen_clock */
    private \frozen_clock $clock;

    /** @var int */
    private int $now;

    /**
     * Every test starts with an empty ledger.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->clock = $this->mock_clock_with_frozen();
        $this->now = $this->clock->time();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Unpacks a file into a folder.
     *
     * @param string $path
     * @return string
     */
    private function unpack(string $path): string {
        $folder = make_request_directory();
        $this->assertNotFalse(get_file_packer('application/zip')->extract_to_pathname($path, $folder));
        return $folder;
    }

    /**
     * Lines of a file with JSON.
     *
     * @param string $path
     * @return array[]
     */
    private function lines(string $path): array {
        return array_map(fn(string $line): array => json_decode($line, true), file($path));
    }

    /**
     * The files belong together, and the ledger notes what was handed out.
     */
    public function test_make(): void {
        $ada = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => '=Lovelace']);
        $manager = $this->generator->create_approver();
        $this->setUser($manager);
        $issue = $this->generator->create_credential(['userid' => $ada->id]);
        $file = document::get_or_create((int) $issue->id);
        $revoked = $this->generator->create_credential();
        ledger::revoke((int) $revoked->id, 'error');
        $erased = $this->generator->create_credential();
        ledger::erase((int) $erased->id);
        $this->setAdminUser();
        $request = $this->generator->create_request();
        $this->setUser($manager);
        requests::sign((int) $request->id, 1, 1, 'approved', 'Internal note');
        $this->generator->use_time_stamps();
        // The certificate is valid from the real time on.
        $this->clock->bump(60);
        $anchor = anchors::create();
        $head = chain::head();

        $sink = $this->redirectEvents();
        $folder = $this->unpack((new binder($this->now, $this->now + 1, documents: true))->make());
        $sums = file_get_contents("{$folder}/SHA256SUMS");
        foreach (explode("\n", trim($sums)) as $line) {
            [$sum, $name] = explode('  ', $line);
            $this->assertSame($sum, hash_file('sha256', "{$folder}/{$name}"));
        }
        $this->assertSame($file->get_content(), file_get_contents("{$folder}/documents/{$issue->code}.pdf"));
        $this->assertCount(1, glob("{$folder}/documents/*"));
        $this->assertSame($anchor->entryhash, file_get_contents("{$folder}/timestamps/{$anchor->seq}.txt"));

        $credentials = array_column($this->lines("{$folder}/credentials.jsonl"), null, 'code');
        $this->assertCount(4, $credentials);
        $this->assertSame('revoked', $credentials[$revoked->code]['status']);
        $this->assertSame([], $credentials[$erased->code]['disclosures']);
        $entries = $this->lines("{$folder}/ledger.jsonl");
        $this->assertCount((int) $head->seq, $entries);
        $this->assertSame($head->entryhash, end($entries)['entryhash']);
        foreach ($entries as $entry) {
            $this->assertSame($entry['entryhash'], chain::hash((object) $entry));
        }

        $this->assertStringContainsString('approved', strtolower(file_get_contents("{$folder}/approvals.csv")));
        $this->assertStringNotContainsString('Internal note', file_get_contents("{$folder}/approvals.csv"));
        $this->assertStringContainsString(fullname($manager), file_get_contents("{$folder}/people.csv"));
        $text = file_get_contents("{$folder}/README.txt");
        $this->assertStringContainsString($head->entryhash, $text);
        $this->assertStringContainsString('The ledger is intact.', $text);
        $this->assertStringContainsString('Example TSA', $text);

        $this->assertSame('binder', chain::head()->action);
        $this->assertSame(hash('sha256', $sums), json_decode(chain::head()->details)->sums);
        $this->assertSame([], verifier::check_ledger());
        $events = array_values(array_filter($sink->get_events(), fn($event): bool => $event instanceof binder_exported));
        $this->assertCount(1, $events);
        $this->assertStringContainsString('binder for auditors', $events[0]->get_description());
        $this->assertStringContainsString('binder.php', $events[0]->get_url()->out(false));
    }

    /**
     * The program for the auditor finds nothing in a good binder, and every kind of change in others.
     */
    public function test_program(): void {
        exec('python3 --version 2>&1', $output, $status);
        if ($status) {
            // The checks on GitHub have Python. There a skipped test would hide that nobody tried the program.
            $this->assertFalse(getenv('GITHUB_ACTIONS'), 'Python is missing.');
            $this->markTestSkipped('This needs Python.');
        }
        $issue = $this->generator->create_credential();
        document::get_or_create((int) $issue->id);
        $path = (new binder($this->now, $this->now + 1, documents: true))->make();
        $changes = [
            'The binder is intact.' => fn(string $folder) => null,
            'credentials.csv: changed' => fn(string $folder) => file_put_contents("{$folder}/credentials.csv", "a\nb\n"),
            'Entry 1: changed' => fn(string $folder) => file_put_contents(
                "{$folder}/ledger.jsonl",
                str_replace('"issued"', '"revoked"', file_get_contents("{$folder}/ledger.jsonl"))
            ),
            'does not match the ledger' => fn(string $folder) => file_put_contents(
                "{$folder}/credentials.jsonl",
                str_replace('expires', 'expired', file_get_contents("{$folder}/credentials.jsonl"))
            ),
            'extra.txt: not in SHA256SUMS' => fn(string $folder) => file_put_contents("{$folder}/extra.txt", 'x'),
            'the PDF file does not match' => fn(string $folder) => file_put_contents(
                "{$folder}/documents/{$issue->code}.pdf",
                'x'
            ),
        ];
        foreach ($changes as $expected => $change) {
            $folder = $this->unpack($path);
            $change($folder);
            $output = [];
            exec('python3 ' . escapeshellarg("{$folder}/check_binder.py") . ' 2>&1', $output, $status);
            $this->assertStringContainsString($expected, implode("\n", $output));
            $this->assertSame($expected === 'The binder is intact.' ? 0 : 1, $status);
        }
    }

    /**
     * Period, template and issuer limit the credentials.
     */
    public function test_filter(): void {
        $tenantid = $this->generator->create_tenant();
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $this->generator->create_credential();
        $codes = fn(binder $binder): array => array_column(
            $this->lines($this->unpack($binder->make()) . '/credentials.jsonl'),
            'code'
        );
        $this->assertCount(2, $codes(new binder($this->now, $this->now + 1)));
        $this->assertSame([$issue->code], $codes(new binder($this->now, $this->now + 1, $templateid)));
        $this->assertSame([$issue->code], $codes(new binder($this->now, $this->now + 1, 0, $tenantid)));
        $this->assertNotContains($issue->code, $codes(new binder($this->now, $this->now + 1, 0, 0)));
        $this->assertSame([], $codes(new binder($this->now - DAYSECS, $this->now)));
        $this->assertSame([], $codes(new binder($this->now + 1, $this->now + DAYSECS)));
    }

    /**
     * A damaged ledger is part of the binder, so that nobody can hide it.
     */
    public function test_damaged(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        document::get_or_create((int) $issue->id);
        $DB->set_field(ledger::TABLE, 'timeexpires', 4000000000, ['id' => $issue->id]);
        $folder = $this->unpack((new binder($this->now, $this->now + 1, documents: true))->make());
        $text = file_get_contents("{$folder}/README.txt");
        $this->assertStringContainsString("Credential {$issue->id}: does not match the chain", $text);
        $this->assertStringNotContainsString('The ledger is intact.', $text);
    }

    /**
     * The last day belongs to the period.
     */
    public function test_form(): void {
        $this->setAdminUser();
        $day = make_timestamp(2026, 12, 22);
        $period = binder_form::period((object) ['start' => $day, 'end' => $day]);
        $this->assertSame([$day, make_timestamp(2026, 12, 23)], [$period['start'], $period['end']]);
        $data = ['start' => $day, 'end' => $day, 'templateid' => 0, 'tenantid' => -1, 'documents' => 1];
        $this->assertSame([], (new binder_form())->validation($data, []));
        $data['end'] = $day - DAYSECS;
        $this->assertSame(['end'], array_keys((new binder_form())->validation($data, [])));
    }
}
