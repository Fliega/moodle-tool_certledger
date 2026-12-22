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

namespace tool_certledger\output;

use tool_certledger\local\chain;
use tool_certledger\local\document;
use tool_certledger\local\ledger;
use tool_certledger\local\pades\p12_signer;
use tool_certledger\local\pades\pdf_signer;
use tool_certledger\local\pades\site_certificates;
use tool_certledger\local\scan;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\scan_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\credential_result::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\scan::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\site_certificates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\document::class)]
/**
 * Tests for the check of PDF files.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\output\scan_page
 * @covers     \tool_certledger\output\credential_result
 * @covers     \tool_certledger\local\scan
 * @covers     \tool_certledger\local\pades\site_certificates
 * @covers     \tool_certledger\local\document
 */
final class scan_page_test extends \advanced_testcase {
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
     * Data of the page for a file.
     *
     * @param string $pdf
     * @return array
     */
    private function export(string $pdf): array {
        global $PAGE;
        return (new scan_page(scan::examine($pdf)))->export_for_template($PAGE->get_renderer('core'))['scan'];
    }

    /**
     * Checks which text is shown.
     *
     * @param string $verdict
     * @param array $data
     */
    private function assert_verdict(string $verdict, array $data): void {
        $this->assertSame(get_string("scan:{$verdict}", 'tool_certledger'), $data['verdict']);
    }

    /**
     * The file that was issued, with signature and time stamp.
     */
    public function test_issued(): void {
        $this->generator->sign_documents();
        $this->generator->use_time_stamps();
        $issue = $this->generator->create_credential();
        $data = $this->export(document::get_or_create($issue->id)->get_content());
        $this->assert_verdict('issued', $data);
        $this->assertSame($issue->code, $data['result']['code']);
        $this->assertFalse($data['active']);
        $this->assertCount(1, $data['signatures']);
        $this->assertSame(get_string('signatureowner:site', 'tool_certledger'), $data['signatures'][0]['owner']);
        $this->assertStringContainsString('Example TSA', $data['signatures'][0]['timestamp']);

        // Two files with one certificate, which is in the chain once.
        document::get_or_create($this->generator->create_credential()->id);
        $this->assertSame([], verifier::check_ledger());
        global $DB;
        $this->assertSame(1, $DB->count_records(chain::TABLE, ['action' => 'certificate']));
    }

    /**
     * The status is the one of today, and the name follows the settings.
     */
    public function test_revoked(): void {
        set_config('showname', 0, 'tool_certledger');
        $issue = $this->generator->create_credential();
        $pdf = document::get_or_create($issue->id)->get_content();
        ledger::revoke($issue->id, 'fraud', 'Secret note');
        $data = $this->export($pdf);
        $this->assert_verdict('issued', $data);
        $this->assertSame(get_string('status:revoked', 'tool_certledger'), $data['result']['status']['label']);
        $this->assertNull($data['result']['recipient']);
        $this->assertStringNotContainsString('Secret note', json_encode($data));

        ledger::erase($issue->id);
        $this->assert_verdict('issued', $this->export($pdf));
    }

    /**
     * Something was added to an issued file, signed or not.
     */
    public function test_extended(): void {
        $issue = $this->generator->create_credential();
        $pdf = document::get_or_create($issue->id)->get_content();
        $data = $this->export("{$pdf}5 0 obj\n<</S /JavaScript>>\nendobj\n%%EOF\n");
        $this->assert_verdict('extended', $data);
        $this->assertTrue($data['active']);
        $this->assertSame($issue->code, $data['result']['code']);

        $this->generator->sign_documents();
        $pdf = document::get_or_create($this->generator->create_credential()->id)->get_content();
        $data = $this->export("{$pdf}\n%%EOF\n");
        $this->assert_verdict('extended', $data);
        $this->assertTrue($data['signatures'][0]['added']);
    }

    /**
     * Files that were not issued, whoever signed them.
     */
    public function test_not_issued(): void {
        $this->generator->sign_documents();
        $pdf = document::get_or_create($this->generator->create_credential()->id)->get_content();
        $data = $this->export(str_replace('/Rect [0 0 0 0]', '/Rect [0 0 0 1]', $pdf));
        $this->assert_verdict('notissued', $data);
        $this->assertNull($data['result']);
        $this->assertSame('Not valid', $data['signatures'][0]['label']);
        $this->assertNull($data['signatures'][0]['name']);

        // Someone else with a certificate in the same name.
        $unsigned = substr($pdf, 0, strpos($pdf, '%%EOF') + 6);
        $signer = p12_signer::from_content($this->generator->create_p12(), 'secret');
        $data = $this->export(pdf_signer::sign($unsigned, $signer, false)->content);
        $this->assert_verdict('notissued', $data);
        $this->assertSame('Example Academy', $data['signatures'][0]['name']);
        $this->assertSame(get_string('signatureowner:other', 'tool_certledger'), $data['signatures'][0]['owner']);
        $this->assertFalse($this->export('%PDF-')['hassignatures']);
    }

    /**
     * A hash that was put into the database does not make a file genuine.
     */
    public function test_damaged(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $DB->set_field(ledger::TABLE, 'filehash', hash('sha256', '%PDF-forged'), ['id' => $issue->id]);
        $data = $this->export('%PDF-forged');
        $this->assert_verdict('damaged', $data);
        $this->assertSame(['damaged', 'status'], array_keys($data['result']));

        // The same goes for a certificate in the log.
        $signer = p12_signer::from_content($this->generator->create_p12(), 'secret');
        $DB->insert_record(chain::TABLE, ['seq' => 99, 'issueid' => 0, 'action' => 'certificate', 'actorid' => 0,
            'details' => json_encode(['sha256' => $signer->certificate->fingerprint()]), 'timecreated' => 1,
            'previoushash' => chain::GENESIS, 'entryhash' => chain::GENESIS]);
        $this->assertFalse(site_certificates::knows($signer->certificate));
    }

    /**
     * Uploads that cannot be used.
     *
     * @return array
     */
    public static function upload_provider(): array {
        return [
            'nothing' => [[], 'error:nofile'],
            'empty field' => [['error' => UPLOAD_ERR_NO_FILE], 'error:nofile'],
            'several files' => [['error' => [UPLOAD_ERR_OK]], 'error:nofile'],
            'too large for the server' => [['error' => UPLOAD_ERR_INI_SIZE], 'error:toolarge'],
            'too large' => [['error' => UPLOAD_ERR_OK, 'size' => PHP_INT_MAX], 'error:toolarge'],
            'cut off' => [['error' => UPLOAD_ERR_PARTIAL, 'size' => 1], 'error:upload'],
            'not uploaded' => [['error' => UPLOAD_ERR_OK, 'size' => 1, 'tmp_name' => __FILE__], 'error:upload'],
        ];
    }

    /**
     * Uploads that cannot be used are explained.
     *
     * @dataProvider upload_provider
     * @param array $file
     * @param string $error
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('upload_provider')]
    public function test_upload(array $file, string $error): void {
        try {
            scan::read_upload($file);
            $this->fail('Accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * If signing fails, there is no file, and it works later.
     */
    public function test_failure(): void {
        global $DB;
        $this->generator->sign_documents();
        $path = get_config('tool_certledger', 'p12file');
        set_config('p12file', '/does/not/exist', 'tool_certledger');
        $issue = $this->generator->create_credential();
        try {
            document::get_or_create($issue->id);
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:signature', $e->errorcode);
        }
        $this->assertNull($DB->get_field(ledger::TABLE, 'filehash', ['id' => $issue->id]));
        set_config('p12file', $path, 'tool_certledger');
        $this->assertNotEmpty(document::get_or_create($issue->id));
        $this->assertSame([], verifier::check_ledger());
    }
}
