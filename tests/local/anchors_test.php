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

use tool_certledger\local\pades\signature_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(anchors::class)]
/**
 * Tests for time stamps of the ledger.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\anchors
 */
final class anchors_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an authority.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->generator->use_time_stamps();
        set_config('anchorledger', 1, 'tool_certledger');
    }

    /**
     * Each entry gets at most one time stamp.
     */
    public function test_create(): void {
        $this->assertTrue(anchors::is_enabled());
        $this->assertNull(anchors::create());
        $this->assertNull(anchors::latest());
        $this->generator->create_credential();
        $anchor = anchors::create();
        $this->assertSame(chain::head()->entryhash, $anchor->entryhash);
        $this->assertSame('Example TSA', $anchor->authority);
        $this->assertNull(anchors::create());
        $this->generator->create_credential();
        $this->assertNotNull(anchors::create());
        $this->assertEquals(chain::head()->seq, anchors::latest()->seq);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * An entry that is written again with all hashes after it is noticed.
     */
    public function test_rewritten_ledger(): void {
        global $DB;
        $this->generator->create_credential();
        anchors::create();
        $entry = $DB->get_record(chain::TABLE, []);
        $entry->timecreated--;
        $entry->entryhash = chain::hash($entry);
        $DB->update_record(chain::TABLE, $entry);
        $problems = verifier::check_ledger();
        $this->assertCount(1, $problems);
        $this->assertStringContainsString('Entry 1: changed or deleted after its time stamp', $problems[0]);

        $DB->set_field(anchors::TABLE, 'entryhash', $entry->entryhash, []);
        $this->assertSame(['Time stamp for entry 1: not valid'], anchors::check());
        $DB->set_field(anchors::TABLE, 'token', 'abc', []);
        $this->assertSame(['Time stamp for entry 1: not valid'], anchors::check());
    }

    /**
     * Nothing is stored without a valid answer.
     */
    public function test_failure(): void {
        global $DB;
        $this->generator->create_credential();
        $this->generator->use_time_stamps(null, 'emailProtection');
        try {
            anchors::create();
            $this->fail('No exception');
        } catch (signature_exception $e) {
            $this->assertStringContainsString('not valid', $e->debuginfo);
        }
        $this->assertSame(0, $DB->count_records(anchors::TABLE));
        set_config('tsaurl', '', 'tool_certledger');
        $this->assertFalse(anchors::is_enabled());
    }
}
