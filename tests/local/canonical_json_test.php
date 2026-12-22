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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\canonical_json::class)]
/**
 * Tests for the canonical JSON.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\canonical_json
 */
final class canonical_json_test extends \advanced_testcase {
    /**
     * The order of keys does not matter, the order of a list does.
     */
    public function test_encode(): void {
        $this->assertSame(
            "{\"a\":[2,1],\"b\":{\"x\":\"é/\u{2028}\",\"y\":null}}",
            canonical_json::encode(['b' => ['y' => null, 'x' => "é/\u{2028}"], 'a' => [2, 1]])
        );
    }

    /**
     * Floats are refused.
     */
    public function test_float(): void {
        $this->expectException(\coding_exception::class);
        canonical_json::encode(['a' => ['b' => 1.5]]);
    }

    /**
     * Decimals can be allowed. Whole numbers lose their fraction, as in RFC 8785.
     */
    public function test_decimals(): void {
        $this->assertSame('{"a":[1.5,2,9999.99,0.1]}', canonical_json::encode(['a' => [1.5, 2.0, 9999.99, 0.1]], true));
        $this->expectException(\coding_exception::class);
        canonical_json::encode(['a' => 1 / 3], true);
    }
}
