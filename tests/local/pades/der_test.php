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

namespace tool_certledger\local\pades;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\der::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\der_node::class)]
/**
 * Tests for reading and writing ASN.1.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\pades\der
 * @covers     \tool_certledger\local\pades\der_node
 */
final class der_test extends \advanced_testcase {
    /**
     * Numbers, lengths and identifiers as other programs write them.
     */
    public function test_encode(): void {
        $this->assertSame('06092a864886f70d010702', bin2hex(der::oid(cms::SIGNED_DATA)));
        $this->assertSame('0608 2a8648ce3d040302', substr_replace(bin2hex(der::oid(cms::ECDSA_SHA256)), ' ', 4, 0));
        $this->assertSame('020100', bin2hex(der::integer("\0\0")));
        $this->assertSame('02020080', bin2hex(der::integer("\x80")));
        $this->assertSame('308180', substr(bin2hex(der::sequence(str_repeat('a', 128))), 0, 6));
        $this->assertSame('30820100', substr(bin2hex(der::sequence(str_repeat('a', 256))), 0, 8));
        $this->assertSame('3106020101020102', bin2hex(der::set(der::integer("\2"), der::integer("\1"))));
    }

    /**
     * What was written can be read again.
     */
    public function test_decode(): void {
        $node = der_node::parse(der::sequence(der::octets(str_repeat('x', 300)), der::oid('1.2.3')) . 'more');
        $this->assertCount(2, $node->children());
        $this->assertSame(str_repeat('x', 300), $node->child(0, der::OCTETS)->content);
        $this->assertTrue($node->child(1)->is_oid('1.2.3'));
        $this->assertStringEndsNotWith('more', $node->raw);
    }

    /**
     * Data that is not DER.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'empty' => [''],
            'only a type' => ["\x30"],
            'too short' => ["\x30\x05abc"],
            'open end' => ["\x30\x80\0\0"],
            'huge length' => ["\x30\x84\xff\xff\xff\xff"],
            'length of the length' => ["\x30\x89\1\1\1\1\1\1\1\1\1"],
            'length cut off' => ["\x30\x82\1"],
            'long type' => ["\x1f\1\0"],
        ];
    }

    /**
     * Data that is not DER is refused.
     *
     * @dataProvider invalid_provider
     * @param string $data
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid(string $data): void {
        $this->expectException(\UnexpectedValueException::class);
        der_node::parse($data);
    }

    /**
     * An element that is missing or of another type is not used.
     */
    public function test_child(): void {
        $this->expectException(\UnexpectedValueException::class);
        der_node::parse(der::sequence(der::octets('x')))->child(0, der::OID);
    }
}
