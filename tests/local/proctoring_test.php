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

namespace tool_certledger\local;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\proctoring::class)]
/**
 * Tests for the reference to a supervised session.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\proctoring
 */
final class proctoring_test extends \basic_testcase {
    /**
     * Values are cleaned, empty ones left out.
     */
    public function test_details(): void {
        $this->assertSame([], proctoring::details(' ', ''));
        $this->assertSame(['proctoringreference' => 'S-1'], proctoring::details(' S-1 ', ''));
        $details = proctoring::details('S-1', str_repeat('AB', 32));
        $this->assertSame(str_repeat('ab', 32), $details['proctoringhash']);
        $this->assertSame($details, proctoring::pick($details + ['recipientid' => '5']));
    }

    /**
     * Wrong values.
     *
     * @return array[]
     */
    public static function wrong_provider(): array {
        return [
            'hash without reference' => ['', str_repeat('a', 64), 'error:proctoringreference'],
            'short hash' => ['S-1', 'abc', 'error:proctoringhash'],
            'long reference' => [str_repeat('x', 101), '', 'error:proctoringreference'],
            'HTML' => ['<b>S</b>', '', 'error:proctoringreference'],
        ];
    }

    /**
     * Wrong values are refused.
     *
     * @dataProvider wrong_provider
     * @param string $reference
     * @param string $hash
     * @param string $error
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrong_provider')]
    public function test_wrong(string $reference, string $hash, string $error): void {
        try {
            proctoring::details($reference, $hash);
            $this->fail('Accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }
}
