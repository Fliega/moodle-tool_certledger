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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\claim::class)]
/**
 * Tests for the personal details.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\claim
 */
final class claim_test extends \advanced_testcase {
    /**
     * A claim can be read back and has the same digest.
     */
    public function test_round_trip(): void {
        $claim = claim::create('recipientname', 'Zoë "Ada" / Lovelace');
        $read = claim::from_disclosure($claim->disclosure);
        $this->assertSame('recipientname', $read->name);
        $this->assertSame('Zoë "Ada" / Lovelace', $read->value);
        $this->assertSame($claim->digest(), $read->digest());
    }

    /**
     * The same value has another digest every time, so it cannot be guessed from the digest.
     */
    public function test_salt(): void {
        $this->assertNotSame(claim::create('a', 'b')->digest(), claim::create('a', 'b')->digest());
    }

    /**
     * The digest is that of the SD-JWT specification (RFC 9901, section 4.2.3).
     */
    public function test_digest_of_specification(): void {
        $claim = claim::from_disclosure('WyJfMjZiYzRMVC1hYzZxMktJNmNCVzVlcyIsICJmYW1pbHlfbmFtZSIsICJNw7ZiaXVzIl0');
        $this->assertSame('Möbius', $claim->value);
        $this->assertSame('X9yH0Ajrdm1Oij4tWso9UzzKJvPoDxwmuEcO3XAdRC0', $claim->digest());
    }

    /**
     * Damaged data is not a claim.
     */
    public function test_damaged(): void {
        foreach (['', '***', 'e30', 'WzEsMiwzXQ', 'WyJhIiwiYiJd'] as $disclosure) {
            $this->assertNull(claim::from_disclosure($disclosure), $disclosure);
        }
    }
}
