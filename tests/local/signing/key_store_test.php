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

use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\key_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\signing_key::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\issuer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\signing_key_created::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\signing_key_withdrawn::class)]
/**
 * Tests for creating, replacing and withdrawing keys.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\key_store
 * @covers     \tool_certledger\local\signing\signing_key
 * @covers     \tool_certledger\local\signing\issuer
 * @covers     \tool_certledger\event\signing_key_created
 * @covers     \tool_certledger\event\signing_key_withdrawn
 */
final class key_store_test extends \advanced_testcase {
    /**
     * Names of the published keys.
     *
     * @return string[]
     */
    private function published(): array {
        return array_column(issuer::document('jwks')['keys'], 'kid');
    }

    /**
     * Replaced keys stay published without their private part, withdrawn ones do not.
     */
    public function test_life_of_a_key(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertFalse(key_store::is_ready());
        $this->assertSame([], $this->published());

        $sink = $this->redirectEvents();
        key_store::replace();
        $this->assertTrue(key_store::is_ready());
        $old = key_store::current(signing_key::EDDSA);
        $this->assertStringStartsWith('sodium:', $old->secret);

        key_store::replace();
        $this->assertCount(6, $sink->get_events());
        $this->assertNotSame($old->id(), key_store::current(signing_key::EDDSA)->id());
        $this->assertCount(6, $this->published());
        $this->assertSame(3, $DB->count_records_select(key_store::TABLE, 'secret IS NULL'));

        $sink->clear();
        $id = (int) $DB->get_field(key_store::TABLE, 'id', ['kid' => $old->id()]);
        key_store::withdraw($id);
        $this->assertInstanceOf(\tool_certledger\event\signing_key_withdrawn::class, $sink->get_events()[0]);
        $this->assertStringContainsString($old->id(), $sink->get_events()[0]->get_description());
        $this->assertNotContains($old->id(), $this->published());
        $this->assertTrue(key_store::is_ready());
        $this->assertSame([], verifier::check_ledger());

        $this->expectExceptionMessage(get_string('error:keywithdrawn', 'tool_certledger'));
        key_store::withdraw($id);
    }

    /**
     * Without a key in use nothing can be signed.
     */
    public function test_no_key(): void {
        global $DB;
        $this->resetAfterTest();
        key_store::replace();
        key_store::withdraw((int) $DB->get_field(key_store::TABLE, 'id', ['algorithm' => signing_key::RS256]));
        $this->assertFalse(key_store::is_ready());
        $this->assertTrue(key_store::has(signing_key::EDDSA));
        $this->expectExceptionMessage(get_string('error:nokey', 'tool_certledger'));
        key_store::current(signing_key::RS256);
    }

    /**
     * Signatures with the elliptic curve have a fixed length, also when one of their numbers is short.
     */
    public function test_elliptic_curve(): void {
        $this->resetAfterTest();
        $key = signing_key::generate(signing_key::ES256);
        $public = \Firebase\JWT\JWK::parseKey($key->jwk, signing_key::ES256);
        for ($i = 0; $i < 600; $i++) {
            $signature = $key->sign("a.{$i}");
            $this->assertSame(64, strlen($signature));
        }
        $token = jwt::sign(['a' => 1], $key, ['typ' => 'JWT']);
        $this->assertSame(1, \Firebase\JWT\JWT::decode($token, $public)->a);
    }

    /**
     * A key that was slipped into the database, changed or deleted is found.
     */
    public function test_check(): void {
        global $DB;
        $this->resetAfterTest();
        key_store::replace();
        $this->assertSame([], key_store::check());

        $foreign = signing_key::generate(signing_key::EDDSA);
        $record = $DB->get_record(key_store::TABLE, ['algorithm' => signing_key::EDDSA]);
        $slipped = clone $record;
        $slipped->kid = $foreign->id();
        $slipped->publickey = json_encode($foreign->jwk);
        $slipped->id = $DB->insert_record(key_store::TABLE, $slipped);
        $this->assertCount(1, key_store::check());
        $DB->delete_records(key_store::TABLE, ['id' => $slipped->id]);

        $DB->set_field(key_store::TABLE, 'publickey', json_encode($foreign->jwk), ['id' => $record->id]);
        $this->assertCount(1, key_store::check());

        $DB->delete_records(key_store::TABLE, ['id' => $record->id]);
        $this->assertStringContainsString('deleted', verifier::check_ledger()[0]);
    }

    /**
     * The documents for verifiers name the same keys and contain no private part.
     */
    public function test_documents(): void {
        $this->resetAfterTest();
        key_store::replace();
        $controller = issuer::document('');
        $this->assertSame(issuer::id(), $controller['id']);
        $this->assertSame($controller['assertionMethod'], array_column($controller['verificationMethod'], 'id'));
        $types = array_column($controller['verificationMethod'], 'type');
        $this->assertEqualsCanonicalizing(['Multikey', 'JsonWebKey', 'JsonWebKey'], $types);
        $this->assertSame(issuer::document('jwks'), issuer::document('metadata')['jwks']);
        $kid = $this->published()[0];
        $this->assertSame($kid, issuer::document('jwk', $kid)['kid']);
        $this->assertNull(issuer::document('jwk', 'unknown'));
        $this->assertNull(issuer::document('unknown'));
        $this->assertSame(issuer::credential_type(), issuer::document('type')['vct']);
        foreach (issuer::document('jwks')['keys'] as $jwk) {
            $this->assertArrayNotHasKey('d', $jwk);
        }
    }
}
