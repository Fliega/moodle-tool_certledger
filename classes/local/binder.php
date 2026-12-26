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
use tool_certledger\local\approval\requests;
use tool_certledger\local\credits\report;

/**
 * Everything an auditor needs to check the credentials of a period without access to the site, in a ZIP file.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class binder {
    /** @var int Most credentials in a binder with PDF files */
    public const MAX_DOCUMENTS = 2000;

    /** @var string Program for the auditor, in the folder of the plugin */
    private const PROGRAM = 'extra/check_binder.py';

    /** @var string */
    private readonly string $folder;

    /** @var (string|\stored_file)[] Paths and stored files by name in the ZIP file */
    private array $files = [];

    /** @var string[] SHA-256 by name in the ZIP file */
    private array $sums = [];

    /**
     * Constructor.
     *
     * @param int $start
     * @param int $end Not part of the period
     * @param int $templateid 0 for all
     * @param int|null $tenantid 0 for the site itself, null for all
     * @param bool $documents With PDF files
     */
    public function __construct(
        /** @var int */
        private readonly int $start,
        /** @var int */
        private readonly int $end,
        /** @var int */
        private readonly int $templateid = 0,
        /** @var int|null */
        private readonly ?int $tenantid = null,
        /** @var bool */
        private readonly bool $documents = false,
    ) {
        $this->folder = make_request_directory();
    }

    /**
     * Makes the ZIP file. Its list of hashes is noted in the ledger.
     *
     * @return string Path
     * @throws \moodle_exception
     */
    public function make(): string {
        $count = report::count($this->start, $this->end, $this->templateid, $this->tenantid);
        if ($this->documents && $count > self::MAX_DOCUMENTS) {
            throw new \moodle_exception('error:bindersize', 'tool_certledger', '', self::MAX_DOCUMENTS);
        }
        $problems = site_language::run(fn(): array => verifier::check_ledger());
        $head = chain::head();
        site_language::run(function () use ($count, $problems, $head): void {
            $rows = report::period($this->start, $this->end, $this->templateid, $this->tenantid);
            $this->add_table('credentials', report::columns(), $rows);
            $this->add_table('approvals', self::approval_columns(), $this->approvals());
            $this->add_table('people', ['id' => 'ID', 'name' => get_string('name')], $this->people());
            $this->add_text('README.txt', $this->introduction($count, $problems, $head));
        });
        $this->add_lines('credentials.jsonl', $this->credentials());
        $this->add_lines('ledger.jsonl', $this->entries((int) ($head->seq ?? 0)));
        $this->add_anchors();
        $this->add_file('check_binder.py', dirname(__DIR__, 2) . '/' . self::PROGRAM);

        ksort($this->sums, SORT_STRING);
        $sums = '';
        foreach ($this->sums as $name => $sum) {
            $sums .= "{$sum}  {$name}\n";
        }
        $this->add_text('SHA256SUMS', $sums);
        $path = "{$this->folder}/binder.zip";
        if (!get_file_packer('application/zip')->archive_to_pathname($this->files, $path, false)) {
            throw new \moodle_exception('error:binder', 'tool_certledger');
        }
        $details = [
            'sums' => hash('sha256', $sums),
            'start' => $this->start,
            'end' => $this->end,
            'template' => $this->templateid,
            'tenant' => $this->tenantid,
            'documents' => $this->documents,
        ];
        chain::exclusive(fn() => chain::append(0, 'binder', $details));
        binder_exported::create_from_details($details)->trigger();
        return $path;
    }

    /**
     * Payloads exactly as they were hashed, the personal details behind their digests, and the PDF files if they are wanted.
     *
     * @return \Generator
     */
    private function credentials(): \Generator {
        global $DB;
        foreach (report::issues($this->start, $this->end, $this->templateid, $this->tenantid) as $issue) {
            if ($this->documents && ($file = document::find($issue))) {
                $this->add_file("documents/{$issue->code}.pdf", $file);
            }
            yield [
                'id' => (int) $issue->id,
                'code' => $issue->code,
                'status' => $issue->status,
                'payload' => $issue->payload,
                'details' => (object) verifier::claims((int) $issue->id),
                'disclosures' => $DB->get_fieldset_select(ledger::CLAIMS, 'disclosure', 'issueid = ?', [$issue->id]),
            ];
        }
    }

    /**
     * The whole ledger, because every entry needs the one before it.
     *
     * @param int $last What was added since the check is left out
     * @return \Generator
     */
    private function entries(int $last): \Generator {
        global $DB;
        $entries = $DB->get_recordset_select(chain::TABLE, 'seq <= ?', [$last], 'seq');
        foreach ($entries as $entry) {
            yield [
                'seq' => (int) $entry->seq,
                'issueid' => (int) $entry->issueid,
                'action' => $entry->action,
                'actorid' => (int) $entry->actorid,
                'details' => $entry->details,
                'timecreated' => (int) $entry->timecreated,
                'previoushash' => $entry->previoushash,
                'entryhash' => $entry->entryhash,
            ];
        }
        $entries->close();
    }

    /**
     * Headings for the decisions of approvers.
     *
     * @return string[]
     */
    private static function approval_columns(): array {
        return [
            'code' => get_string('code', 'tool_certledger'),
            'stage' => get_string('stage', 'tool_certledger'),
            'role' => get_string('role'),
            'person' => get_string('name'),
            'decision' => get_string('decision', 'tool_certledger'),
            'time' => get_string('time'),
        ];
    }

    /**
     * Decisions of approvers for the credentials of the period, without their internal notes.
     *
     * @return \Generator
     */
    private function approvals(): \Generator {
        global $DB;
        $roles = role_get_names(\core\context\system::instance(), ROLENAME_ORIGINAL, true);
        foreach (report::issues($this->start, $this->end, $this->templateid, $this->tenantid) as $issue) {
            $sql = "SELECT s.*
                      FROM {" . requests::SIGNOFFS . "} s
                      JOIN {" . requests::TABLE . "} r ON r.id = s.requestid
                     WHERE r.issueid = ?
                  ORDER BY s.id";
            foreach ($DB->get_records_sql($sql, [$issue->id]) as $signoff) {
                yield [
                    'code' => $issue->code,
                    'stage' => (int) $signoff->stage,
                    'role' => $roles[$signoff->roleid] ?? $signoff->roleid,
                    'person' => self::person((int) $signoff->userid),
                    'decision' => get_string("status:{$signoff->decision}", 'tool_certledger'),
                    'time' => gmdate('Y-m-d\TH:i:s\Z', (int) $signoff->timecreated),
                ];
            }
        }
    }

    /**
     * Names of those who acted in the ledger, which has only their ids.
     *
     * @return \Generator
     */
    private function people(): \Generator {
        global $DB;
        $sql = 'SELECT DISTINCT actorid FROM {' . chain::TABLE . '} WHERE actorid > 0 ORDER BY actorid';
        foreach ($DB->get_fieldset_sql($sql) as $userid) {
            yield ['id' => (int) $userid, 'name' => self::person((int) $userid)];
        }
    }

    /**
     * Name of a member of staff.
     *
     * @param int $userid
     * @return string
     */
    private static function person(int $userid): string {
        $user = \core_user::get_user($userid);
        return $user && !$user->deleted ? fullname($user, true) : get_string('unknownuser');
    }

    /**
     * What the files are, and the result of the check.
     *
     * @param int $count
     * @param string[] $problems
     * @param \stdClass|null $head Last entry of the ledger
     * @return string
     */
    private function introduction(int $count, array $problems, ?\stdClass $head): string {
        global $CFG, $SITE;
        $anchor = anchors::latest();
        return get_string('binderreadme', 'tool_certledger', [
            'site' => format_string($SITE->fullname, true, ['escape' => false]),
            'url' => $CFG->wwwroot,
            'start' => gmdate('Y-m-d\TH:i:s\Z', $this->start),
            'end' => gmdate('Y-m-d\TH:i:s\Z', $this->end),
            'count' => $count,
            'made' => gmdate('Y-m-d\TH:i:s\Z', \core\di::get(\core\clock::class)->time()),
            'entries' => (int) ($head->seq ?? 0),
            'hash' => $head->entryhash ?? '-',
            'anchor' => $anchor ? gmdate('Y-m-d\TH:i:s\Z', (int) $anchor->timestamped) . ", {$anchor->authority}" : '-',
            'result' => $problems ? implode("\n", $problems) : get_string('ledgerintact', 'tool_certledger'),
        ]) . "\n";
    }

    /**
     * Adds the time stamps of the ledger in the form that OpenSSL can check.
     */
    private function add_anchors(): void {
        global $DB;
        foreach ($DB->get_records(anchors::TABLE, null, 'seq') as $anchor) {
            $this->add_text("timestamps/{$anchor->seq}.txt", $anchor->entryhash);
            $this->add_text("timestamps/{$anchor->seq}.tst", (string) base64_decode($anchor->token));
        }
    }

    /**
     * Adds a table as CSV file.
     *
     * @param string $name
     * @param string[] $columns
     * @param iterable $rows
     */
    private function add_table(string $name, array $columns, iterable $rows): void {
        $this->add_file("{$name}.csv", \core\dataformat::write_data("binder-{$name}", 'csv', $columns, $rows));
    }

    /**
     * Adds a file with one JSON object per line.
     *
     * @param string $name
     * @param iterable $lines
     */
    private function add_lines(string $name, iterable $lines): void {
        $path = "{$this->folder}/{$name}";
        $file = fopen($path, 'wb');
        foreach ($lines as $line) {
            fwrite($file, json_encode($line, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        }
        fclose($file);
        $this->add_file($name, $path);
    }

    /**
     * Adds a text.
     *
     * @param string $name
     * @param string $content
     */
    private function add_text(string $name, string $content): void {
        $path = "{$this->folder}/" . str_replace('/', '-', $name);
        file_put_contents($path, $content);
        $this->add_file($name, $path);
    }

    /**
     * Adds a file.
     *
     * @param string $name
     * @param string|\stored_file $file Path or stored file
     */
    private function add_file(string $name, string|\stored_file $file): void {
        $this->files[$name] = $file;
        $this->sums[$name] = is_string($file) ? hash_file('sha256', $file) : hash('sha256', $file->get_content());
    }
}
