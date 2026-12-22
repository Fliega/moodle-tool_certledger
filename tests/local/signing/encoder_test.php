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

namespace tool_certledger\local\signing;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\encoder::class)]
/**
 * Tests for the text forms.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\encoder
 */
final class encoder_test extends \advanced_testcase {
    /**
     * Zero bytes at the start become ones, as in Bitcoin.
     */
    public function test_multibase58(): void {
        $this->assertSame('z', encoder::multibase58(''));
        $this->assertSame('z112', encoder::multibase58("\0\0\x01"));
        $this->assertSame('zJxF12TrwUP45BMd', encoder::multibase58('Hello World'));
    }

    /**
     * The same UUID as other implementations of version 5 make.
     */
    public function test_uuid_urn(): void {
        $this->assertSame('urn:uuid:6639460f-3425-5329-8097-a58f06127860', encoder::uuid_urn('https://example.com/a'));
    }
}
