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

use tool_certledger\event\document_created;
use tool_certledger\task\create_document;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\document::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\design_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\create_document::class)]
/**
 * Tests for the PDF files of credentials.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\document
 * @covers     \tool_certledger\local\design_store
 * @covers     \tool_certledger\task\create_document
 */
final class document_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an empty ledger.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Cron makes the file. It is made only once, and its hash is in the chain.
     */
    public function test_create(): void {
        $issue = $this->generator->create_credential();
        $this->assertTrue(document::is_available($issue));
        $sink = $this->redirectEvents();
        $this->runAdhocTasks(create_document::class);

        $issue = verifier::find($issue->code);
        $file = document::get_or_create((int) $issue->id);
        $this->assertStringStartsWith('%PDF-', $file->get_content());
        $this->assertSame(hash('sha256', $file->get_content()), $issue->filehash);
        $this->assertSame($issue->filehash, json_decode(chain::head()->details)->sha256);
        $this->assertCount(1, array_filter($sink->get_events(), fn($event): bool => $event instanceof document_created));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * The recipient who opens the file first is not named in the chain, as entries stay after erasure.
     */
    public function test_erase(): void {
        $issue = $this->generator->create_credential();
        $this->setUser($issue->userid);
        document::get_or_create($issue->id);
        $this->assertEquals(0, chain::head()->actorid);

        $this->setAdminUser();
        ledger::erase($issue->id);
        $issue = verifier::find($issue->code);
        $this->assertNotEmpty($issue->filehash);
        $this->assertFalse(document::is_available($issue));
        $this->assertTrue(document::is_intact($issue));
        $this->assertTrue(verifier::is_intact($issue));
        $this->assertSame([], verifier::check_ledger());
        $this->expectExceptionMessage(get_string('error:nodocument', 'tool_certledger'));
        document::get_or_create((int) $issue->id);
    }

    /**
     * Nothing new is made after a revocation, but an existing file stays available.
     */
    public function test_revoked(): void {
        $early = $this->generator->create_credential();
        document::get_or_create($early->id);
        ledger::revoke($early->id, 'error');
        $this->assertNotEmpty(document::get_or_create($early->id));

        $late = $this->generator->create_credential();
        ledger::revoke($late->id, 'error');
        $this->assertFalse(document::is_available(verifier::find($late->code)));
        $this->expectExceptionMessage(get_string('error:nodocument', 'tool_certledger'));
        document::get_or_create($late->id);
    }

    /**
     * Another file or hash is noticed, and such a file is not handed out.
     */
    public function test_changed(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $file = document::get_or_create($issue->id);
        $record = ['contextid' => $file->get_contextid(), 'component' => 'tool_certledger', 'filearea' => document::FILEAREA,
            'itemid' => $issue->id, 'filepath' => '/', 'filename' => 'credential.pdf'];
        document::delete($issue->id);
        $this->assertStringContainsString('document changed or missing', verifier::check_ledger()[0]);
        get_file_storage()->create_file_from_string($record, '%PDF-other');
        $this->assertCount(1, verifier::check_ledger());
        try {
            document::get_or_create($issue->id);
            $this->fail('Handed out');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:documentchanged', $e->errorcode);
        }

        // Matching the hash to the file does not help, as the chain has the right one.
        $DB->set_field(ledger::TABLE, 'filehash', hash('sha256', '%PDF-other'), ['id' => $issue->id]);
        $this->assertStringContainsString('does not match the chain', verifier::check_ledger()[0]);
    }

    /**
     * A file that is gone from the disk is a finding, and does not stop the check of the ledger.
     */
    public function test_missing_on_disk(): void {
        global $CFG;
        $issue = $this->generator->create_credential();
        $hash = document::get_or_create((int) $issue->id)->get_contenthash();
        unlink("{$CFG->dataroot}/filedir/" . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . "/{$hash}");
        $problems = verifier::check_ledger();
        $this->assertCount(1, $problems);
        $this->assertStringContainsString('document changed or missing', $problems[0]);
        $this->expectExceptionMessage(get_string('error:documentchanged', 'tool_certledger'));
        document::get_or_create((int) $issue->id);
    }

    /**
     * A credential keeps the design of the day of issue, with its images.
     */
    public function test_design_frozen(): void {
        global $DB;
        $templateid = $this->generator->create_template();
        $image = get_file_storage()->create_file_from_string([
            'contextid' => \core\context\system::instance()->id, 'component' => 'phpunit', 'filearea' => 'test', 'itemid' => 0,
            'filepath' => '/', 'filename' => 'logo.png',
        ], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'));
        $images = ['logo.png' => $image];
        $data = design::default('cr80')->data;
        $data['background']['image'] = 'logo.png';
        $design = design::from_json(json_encode($data), design_store::hashes($images));
        template_manager::set_design($templateid, $design, $images);
        template_manager::set_design($templateid, $design, $images);
        $this->assertEquals(2, $DB->get_field(template_manager::TABLE, 'version', ['id' => $templateid]));

        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        template_manager::set_design($templateid, design::default('a4portrait'), []);
        $record = design_store::of_payload(json_decode($issue->payload));
        $this->assertSame($design->to_json(), $record->content);
        $this->assertSame(['logo.png'], array_keys(design_store::images((int) $record->id)));
        $pdf = document::get_or_create($issue->id)->get_content();
        $this->assertMatchesRegularExpression('/MediaBox \[0\.0+ 0\.0+ 242\.6\d+ 153\.0\d+\]/', $pdf);
    }

    /**
     * A changed design is noticed before a document is made from it.
     */
    public function test_design_changed(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $DB->set_field(design_store::TABLE, 'content', design::default('cr80')->to_json(), []);
        $this->expectExceptionMessage(get_string('error:designchanged', 'tool_certledger'));
        document::get_or_create($issue->id);
    }

    /**
     * Credentials from before there were designs get the default one.
     */
    public function test_old_payload(): void {
        $record = design_store::of_payload(json_decode('{"template": {}}'));
        $this->assertSame(design::default()->to_json(), $record->content);
    }

    /**
     * The file for the print shop is larger, says where to cut, and leaves no trace.
     */
    public function test_print_file(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $pdf = document::print_file($issue->id);
        $this->assertMatchesRegularExpression('/MediaBox \[0\.0+ 0\.0+ 887\.2\d+ 640\.6\d+\]/', $pdf);
        $this->assertMatchesRegularExpression('/TrimBox \[22\.6\d+ 22\.6\d+ 864\.5\d+ 617\.9\d+\]/', $pdf);
        $this->assertNull($DB->get_field(ledger::TABLE, 'filehash', ['id' => $issue->id]));
        $this->assertFalse($DB->record_exists(chain::TABLE, ['action' => 'document']));
    }

    /**
     * The preview stores nothing.
     */
    public function test_preview(): void {
        global $DB;
        $this->setAdminUser();
        $template = $DB->get_record(template_manager::TABLE, ['id' => $this->generator->create_template()]);
        $this->assertStringStartsWith('%PDF-', document::preview($template, design::default('cr80'), [], false));
        $this->assertSame(0, $DB->count_records(design_store::TABLE));
    }
}
