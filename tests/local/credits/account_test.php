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

namespace tool_certledger\local\credits;

use tool_certledger\local\ledger;
use tool_certledger\output\credits_page;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\credits\account::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\credits\credit_year::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\credits\report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\report_exported::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\credits_page::class)]
/**
 * Tests for credits by year and the list for regulators.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\credits\account
 * @covers     \tool_certledger\local\credits\credit_year
 * @covers     \tool_certledger\local\credits\report
 * @covers     \tool_certledger\event\report_exported
 * @covers     \tool_certledger\output\credits_page
 */
final class account_test extends \advanced_testcase {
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
     * Years follow the setting and the time zone of the site.
     */
    public function test_year(): void {
        $this->setTimezone('Australia/Sydney');
        // This is already the new year in Sydney.
        $time = gmmktime(15, 0, 0, 12, 31, 2026);
        $this->assertSame('2027', credit_year::of($time)->label());
        $this->assertSame($time - 2 * HOURSECS, credit_year::of($time)->start());
        set_config('yearstart', 7, 'tool_certledger');
        $year = credit_year::of($time);
        $this->assertSame('2026/27', $year->label());
        $this->assertSame(365 * DAYSECS, $year->end() - $year->start());
        $this->assertSame('1999/00', (new credit_year(1999))->label());
    }

    /**
     * Expired credentials count, revoked and erased ones do not.
     */
    public function test_account(): void {
        global $PAGE;
        $clock = $this->mock_clock_with_frozen(make_timestamp(2025, 6, 1));
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $short = $this->generator->create_template(['validitydays' => 1]);
        $this->generator->create_credential(['templateid' => $short, 'userid' => $user->id]);
        $clock->bump(YEARSECS);
        $this->generator->create_credential(['templateid' => $short, 'userid' => $user->id]);
        $large = $this->generator->create_template(['ceucredits' => 10.25]);
        $this->generator->create_credential(['templateid' => $large, 'userid' => $user->id]);
        ledger::revoke($this->generator->create_credential(['userid' => $user->id])->id, 'error');
        ledger::erase($this->generator->create_credential()->id);
        $this->generator->create_credential(['templateid' => $this->generator->create_template(['ceucredits' => 0])]);

        $this->assertSame([2026 => 11.75, 2025 => 1.5], account::of_user((int) $user->id));
        $this->assertSame([2026 => '2026', 2025 => '2025'], account::years());
        $this->assertSame(1, account::count_users(new credit_year(2026)));
        $this->assertSame(0, account::count_users(new credit_year(2025), $large));

        $page = new credits_page(2026, 0, 0);
        $data = $page->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(['name' => 'Ada Lovelace', 'amount' => 2, 'credits' => '11.75'], $data['users'][0]);
        $data = (new credits_page(2026, $large, 0))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('10.25', $data['users'][0]['credits']);
    }

    /**
     * The template escapes the names in the filters, so they must not be escaped before.
     */
    public function test_filter_names(): void {
        global $PAGE;
        $templateid = $this->generator->create_template(['name' => 'Laboratory A & B']);
        $tenantid = $this->generator->create_tenant(['name' => 'Academy "C" & D']);
        $data = (new credits_page(2026, 0, 0))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('Laboratory A & B', array_column($data['templates'], 'label', 'value')[$templateid]);
        $this->assertSame('Academy "C" & D', array_column($data['tenants'], 'label', 'value')[$tenantid]);
    }

    /**
     * The list is complete and shows changed records as such.
     */
    public function test_report(): void {
        global $DB;
        $this->mock_clock_with_frozen(make_timestamp(2026, 6, 1, 12));
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace', 'idnumber' => 'N-1']);
        $templateid = $this->generator->create_template(['validitydays' => 30]);
        $this->generator->create_credential(['templateid' => $templateid, 'userid' => $user->id]);
        ledger::revoke($this->generator->create_credential()->id, 'fraud', 'Secret note');
        ledger::erase($this->generator->create_credential()->id);
        $changed = $this->generator->create_credential();
        $DB->set_field(ledger::TABLE, 'credits', 99, ['id' => $changed->id]);

        $rows = iterator_to_array(report::rows(new credit_year(2026)), false);
        $this->assertSame(array_keys(report::columns()), array_keys($rows[0]));
        $this->assertSame(
            ['Ada Lovelace', 'N-1', 'Fire safety', 'PHPUnit test site', '1.50', '2026-06-01', '2026-07-01'],
            array_slice(array_values($rows[0]), 0, 7)
        );
        $states = array_map(fn(string $status): string => get_string("status:{$status}", 'tool_certledger'), [
            'active', 'revoked', 'active', 'damaged',
        ]);
        $this->assertSame($states, array_column($rows, 'status'));
        $this->assertSame('2026-06-01', $rows[1]['revoked']);
        $this->assertSame(get_string('erased', 'tool_certledger'), $rows[2]['recipient']);
        $this->assertStringNotContainsString('Secret', json_encode($rows));

        $this->assertCount(1, iterator_to_array(report::rows(new credit_year(2026), $templateid), false));
        $this->assertCount(0, iterator_to_array(report::rows(new credit_year(2025)), false));

        $event = \tool_certledger\event\report_exported::create_from_filter(2026, $templateid, 'csv');
        $this->assertStringContainsString("the year '2026'", $event->get_description());
        $this->assertStringContainsString('year=2026', $event->get_url()->out(false));
    }
}
