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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\csv_importer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\import_result::class)]
/**
 * Tests for issuing from a file.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\csv_importer
 * @covers     \tool_certledger\output\import_result
 */
final class csv_importer_test extends \advanced_testcase {
    /**
     * Loads a file.
     *
     * @param string $content
     * @return \csv_import_reader
     */
    private function load(string $content): \csv_import_reader {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $reader = new \csv_import_reader(\csv_import_reader::get_new_iid(csv_importer::TYPE), csv_importer::TYPE);
        $this->assertNotFalse($reader->load_csv_content($content, 'UTF-8', 'comma'));
        return $reader;
    }

    /**
     * The preview issues nothing, then good rows are issued and bad ones reported.
     */
    public function test_import(): void {
        global $DB, $PAGE;
        $this->preventResetByRollback();
        $reader = $this->load("Name,Username\nAda,ada\nBob,bob\nNobody,nobody\nAda again,ADA\nCas,cas\n");
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template();
        foreach (['ada', 'bob', 'cas'] as $username) {
            $users[$username] = $this->getDataGenerator()->create_user(['username' => $username]);
        }
        $generator->create_credential(['templateid' => $templateid, 'userid' => $users['bob']->id]);

        $importer = new csv_importer($reader, $templateid);
        $this->assertSame('username', $importer->field);
        $preview = $importer->check();
        $this->assertSame(1, $DB->count_records(ledger::TABLE));
        $this->assertSame(2, $preview['count']);
        $this->assertSame([3, 4, 5], array_column($preview['problems'], 'row'));

        $this->assertSame($preview, $importer->run());
        $this->assertSame(3, $DB->count_records(ledger::TABLE));
        $this->assertSame('csv', json_decode(chain::head()->details)->source);
        $this->assertSame([], verifier::check_ledger());

        // Sending the same file again does no harm.
        $again = $importer->run();
        $this->assertSame(0, $again['count']);
        $output = $PAGE->get_renderer('core');
        $data = (new \tool_certledger\output\import_result($preview, 'Fire safety', 5, $templateid))->export_for_template($output);
        $this->assertTrue($data['canconfirm']);
        $data = (new \tool_certledger\output\import_result($again, 'Fire safety'))->export_for_template($output);
        $this->assertFalse($data['canconfirm']);
        $this->assertCount(5, $data['problems']);
    }

    /**
     * If the template needs approval, a file leads to requests, with the sessions named in it.
     */
    public function test_import_with_approval(): void {
        global $DB;
        $hash = str_repeat('a', 64);
        $reader = $this->load("username,proctoringreference,proctoringhash\nada,S-1,$hash\nbob,S-2,wrong\ncas,,\n");
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['stages' => [$generator->role('manager')]]);
        foreach (['ada', 'bob', 'cas'] as $username) {
            $this->getDataGenerator()->create_user(['username' => $username]);
        }
        $importer = new csv_importer($reader, $templateid);
        $preview = $importer->check();
        $this->assertSame([3], array_column($preview['problems'], 'row'));
        $this->assertSame($preview, $importer->run());
        $this->assertSame(0, $DB->count_records(ledger::TABLE));
        $requests = array_values($DB->get_records(approval\requests::TABLE, null, 'id'));
        $this->assertCount(2, $requests);
        $this->assertSame('S-1', approval\requests::details($requests[0])['proctoringreference']);
        $this->assertSame(['recipientid'], array_keys(approval\requests::details($requests[1])));
        $this->assertSame(0, $importer->check()['count']);
    }

    /**
     * A file has to say who the recipients are.
     */
    public function test_no_column(): void {
        $reader = $this->load("name\nAda\n");
        $this->expectExceptionMessage('username, email, idnumber');
        new csv_importer($reader, 1);
    }
}
