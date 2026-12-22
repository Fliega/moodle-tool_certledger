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

namespace tool_certledger\local\wallet;

use tool_certledger\local\ledger;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\pass::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\wallets::class)]
/**
 * Tests for what passes show.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\wallet\pass
 * @covers     \tool_certledger\local\wallet\wallets
 */
final class pass_test extends \advanced_testcase {
    /**
     * Colours and whether white is easier to read on them than black.
     *
     * @return array
     */
    public static function color_provider(): array {
        return [
            'blue' => ['#0f6cbf', true],
            'black' => ['#000000', true],
            'white' => ['#ffffff', false],
            'yellow' => ['#FFEE00', false],
            'grey' => ['#808080', false],
        ];
    }

    /**
     * Text can be read on every colour.
     *
     * @dataProvider color_provider
     * @param string $color
     * @param bool $white
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('color_provider')]
    public function test_needs_white_text(string $color, bool $white): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['tenantid' => $generator->create_tenant(['color' => $color])]);
        $pass = pass::from_issue($generator->create_credential(['templateid' => $templateid]));
        $this->assertSame($white, $pass->needs_white_text());
    }

    /**
     * Only credentials that count and belong to someone can be added.
     */
    public function test_accept(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['validitydays' => 10, 'gracedays' => 5]);
        $issue = $generator->create_credential(['templateid' => $templateid]);
        $read = fn(): \stdClass => $DB->get_record(ledger::TABLE, ['id' => $issue->id]);
        $this->assertTrue(wallets::accept($read()));
        $clock->bump(12 * DAYSECS);
        $this->assertTrue(wallets::accept($read()));
        $clock->bump(4 * DAYSECS);
        $this->assertFalse(wallets::accept($read()));

        $other = $generator->create_credential();
        ledger::erase((int) $other->id);
        $this->assertFalse(wallets::accept($DB->get_record(ledger::TABLE, ['id' => $other->id])));
    }

    /**
     * Nothing is offered until it is set up.
     */
    public function test_enabled(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->assertFalse(wallets::any());
        set_config('oid4vci', 1, 'tool_certledger');
        $this->assertFalse(wallets::any());
        $generator->use_digital_wallets();
        $this->assertSame(['apple' => false, 'google' => false, 'digital' => true], wallets::enabled());
    }
}
