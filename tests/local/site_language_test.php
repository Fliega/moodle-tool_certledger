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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\site_language::class)]
/**
 * Tests for the language of documents.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\site_language
 */
final class site_language_test extends \advanced_testcase {
    /**
     * The session is the same afterwards, even if the work fails.
     */
    public function test_run(): void {
        global $SESSION;
        $this->resetAfterTest();
        $before = (array) $SESSION;
        $this->assertSame('en', site_language::run(fn(): string => $SESSION->forcelang));
        $this->assertSame($before, (array) $SESSION);
        try {
            site_language::run(fn() => throw new \coding_exception('x'));
            $this->fail('No error');
        } catch (\coding_exception $e) {
            $this->assertSame($before, (array) $SESSION);
        }
    }
}
