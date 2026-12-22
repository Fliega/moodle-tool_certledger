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

use tool_certledger\local\ledger;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\status_list::class)]
/**
 * Tests for the published lists of revoked credentials.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\status_list
 */
final class status_list_test extends \advanced_testcase {
    /**
     * The examples of both standards.
     */
    public function test_bits(): void {
        $token = status_list::bits([0, 3, 4, 5, 7, 8, 9, 13, 15], 16, false);
        $this->assertSame('b9a3', bin2hex($token));
        $this->assertSame('eNrbuRgAAhcBXQ', encoder::base64url(gzcompress($token, 9)));

        $this->assertSame('8001', bin2hex(status_list::bits([0, 15], 16, true)));
        $example = 'H4sIAAAAAAAAA-3BMQEAAADCoPVPbQwfoAAAAAAAAAAAAAAAAAAAAIC3AYbSVKsAQAAA';
        $this->assertSame(
            gzdecode(base64_decode(strtr($example, '-_', '+/'))),
            status_list::bits([], status_list::SIZE, true)
        );
    }

    /**
     * A credential keeps its position, and both lists show whether it is revoked.
     */
    public function test_revoke(): void {
        global $DB;
        $this->resetAfterTest();
        key_store::replace();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        [$issue, $other] = [$generator->create_credential(), $generator->create_credential()];
        $index = status_list::index((int) $issue->id);
        $this->assertSame($index, status_list::index((int) $issue->id));
        $this->assertNotSame($index, status_list::index((int) $other->id));
        $this->assertSame([], verifier::check_ledger());
        $this->assertSame([], $this->revoked());

        ledger::revoke((int) $issue->id, 'error');
        $this->assertSame([$index], $this->revoked());

        // Someone with access to the database cannot simply take the revocation back.
        $DB->set_field(ledger::TABLE, 'status', 'active', ['id' => $issue->id]);
        $this->assertSame([$index], $this->revoked());
    }

    /**
     * A position that was changed in the database does not match the ledger.
     */
    public function test_changed_index(): void {
        global $DB;
        $this->resetAfterTest();
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        $DB->set_field(ledger::TABLE, 'statusindex', 7, ['id' => $issue->id]);
        $this->assertCount(1, verifier::check_ledger());
    }

    /**
     * Only lists with credentials exist, and the first one.
     */
    public function test_exists(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertTrue(status_list::exists(0));
        $this->assertFalse(status_list::exists(1));
        $this->assertFalse(status_list::exists(-1));
        $issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        $DB->set_field(ledger::TABLE, 'statusindex', status_list::SIZE, ['id' => $issue->id]);
        $this->assertTrue(status_list::exists(1));
        $entry = status_list::w3c_entry(status_list::SIZE + 5);
        $this->assertSame('5', $entry['statusListIndex']);
        $this->assertStringContainsString('list=1', $entry['statusListCredential']);
    }

    /**
     * Revoked positions, read from both lists the way a verifier does it.
     *
     * @return int[]
     */
    private function revoked(): array {
        $credential = status_list::credential(0);
        $w3c = gzdecode(base64_decode(strtr(substr($credential['credentialSubject']['encodedList'], 1), '-_', '+/')));
        $keys = \Firebase\JWT\JWK::parseKeySet(issuer::document('jwks'));
        $token = \Firebase\JWT\JWT::decode(status_list::token(0), $keys);
        $ietf = gzuncompress(base64_decode(strtr($token->status_list->lst, '-_', '+/')));
        $found = [[], []];
        for ($i = 0; $i < status_list::SIZE; $i++) {
            if (ord($w3c[$i >> 3]) >> (7 - $i % 8) & 1) {
                $found[0][] = $i;
            }
            if (ord($ietf[$i >> 3]) >> ($i % 8) & 1) {
                $found[1][] = $i;
            }
        }
        $this->assertSame($found[0], $found[1]);
        return $found[0];
    }
}
