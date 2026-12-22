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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\recipient_finder::class)]
/**
 * Tests for finding recipients.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\recipient_finder
 */
final class recipient_finder_test extends \advanced_testcase {
    /**
     * Who is found by which value.
     *
     * @return array
     */
    public static function find_provider(): array {
        return [
            'username' => ['username', ' Ada ', null],
            'email in another case' => ['email', 'ADA@example.com', null],
            'idnumber' => ['idnumber', 'P-1', null],
            'idnumber in another case' => ['idnumber', 'p-1', 'error:usernotfound'],
            'accent' => ['username', 'adá', 'error:usernotfound'],
            'empty' => ['idnumber', ' ', 'error:usernotfound'],
            'two users' => ['idnumber', 'P-2', 'error:userambiguous'],
            'suspended' => ['username', 'eve', 'error:userinactive'],
            'guest' => ['username', 'guest', 'error:userinactive'],
        ];
    }

    /**
     * Only one active user with exactly this value is accepted.
     *
     * @dataProvider find_provider
     * @param string $field
     * @param string $value
     * @param string|null $error Null if Ada is found
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('find_provider')]
    public function test_find(string $field, string $value, ?string $error): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $ada = $generator->create_user(['username' => 'ada', 'email' => 'Ada@example.com', 'idnumber' => 'P-1']);
        $generator->create_user(['username' => 'bob', 'idnumber' => 'P-2']);
        $generator->create_user(['username' => 'cas', 'idnumber' => 'P-2']);
        $generator->create_user(['username' => 'eve', 'suspended' => 1]);
        try {
            $this->assertEquals($ada->id, recipient_finder::find($field, $value)->id);
            $this->assertNull($error);
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * Other fields are refused.
     */
    public function test_unknown_field(): void {
        $this->expectException(\coding_exception::class);
        recipient_finder::find('password', 'x');
    }
}
