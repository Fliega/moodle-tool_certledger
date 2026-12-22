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

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use tool_certledger\local\canonical_json;
use tool_certledger\local\ledger;
use tool_certledger\local\sharing;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\export::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\open_badge::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\sd_jwt::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\jwt::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\status_list::class)]
/**
 * Tests for the signed files, which are read with the JWT library that comes with Moodle.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\export
 * @covers     \tool_certledger\local\signing\open_badge
 * @covers     \tool_certledger\local\signing\sd_jwt
 * @covers     \tool_certledger\local\signing\jwt
 * @covers     \tool_certledger\local\signing\status_list
 */
final class export_test extends \advanced_testcase {
    /**
     * A credential for Ada, with credits and an end.
     *
     * @return \stdClass
     */
    private function create_credential(): \stdClass {
        $this->resetAfterTest();
        key_store::replace();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        return $generator->create_credential([
            'templateid' => $generator->create_template(['name' => 'Fire & safety', 'validitydays' => 10]),
            'userid' => $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace'])->id,
        ]);
    }

    /**
     * The signature of the badge can be checked with the published key, and a change is noticed.
     */
    public function test_badge(): void {
        $issue = $this->create_credential();
        $badge = json_decode(export::make((int) $issue->id, 'badge'), true);
        $this->assertSame('Fire & safety', $badge['name']);
        $this->assertSame('Ada Lovelace', $badge['credentialSubject']['identifier'][0]['identityHash']);
        $this->assertSame(1.5, $badge['credentialSubject']['achievement']['creditsAvailable']);
        $this->assertSame(sharing::verify_url($issue)->out(false), $badge['id']);
        $this->assertSame(gmdate('Y-m-d\TH:i:s\Z', $issue->timeexpires), $badge['validUntil']);

        $this->assertTrue($this->proof_is_valid($badge));
        $badge['credentialSubject']['identifier'][0]['identityHash'] = 'Eve';
        $this->assertFalse($this->proof_is_valid($badge));
    }

    /**
     * The JWT repeats what the standard asks for, and its header leads to the public key.
     */
    public function test_badge_jwt(): void {
        $issue = $this->create_credential();
        $jwt = export::make((int) $issue->id, 'badgejwt');
        $header = json_decode(base64_decode(explode('.', $jwt)[0]));
        $this->assertSame('RS256', $header->alg);
        parse_str(parse_url($header->kid, PHP_URL_QUERY), $params);
        $jwk = issuer::document($params['view'], $params['kid']);
        $claims = JWT::decode($jwt, new \Firebase\JWT\Key(JWK::parseKey($jwk)->getKeyMaterial(), 'RS256'), $header);
        $this->assertSame($claims->issuer->id, $claims->iss);
        $this->assertSame($claims->id, $claims->jti);
        $this->assertSame($claims->credentialSubject->id, $claims->sub);
        $this->assertSame(strtotime($claims->validFrom), $claims->nbf);
        $this->assertSame(strtotime($claims->validUntil), $claims->exp);
    }

    /**
     * An SD-JWT shows only the chosen details, and says nothing about the others.
     */
    public function test_sd_jwt(): void {
        $issue = $this->create_credential();
        $secret = export::make((int) $issue->id, 'sdjwt');
        $this->assertStringEndsWith('~', $secret);
        $this->assertSame(1, substr_count($secret, '~'));
        $claims = JWT::decode(rtrim($secret, '~'), JWK::parseKeySet(issuer::document('jwks')));
        $json = json_encode($claims);
        $this->assertStringNotContainsString('Ada', $json);
        $this->assertStringNotContainsString($issue->code, $json);
        $this->assertSame(issuer::id(), $claims->iss);
        $this->assertCount(2, $claims->_sd);

        $parts = explode('~', export::make((int) $issue->id, 'sdjwt', ['recipientname', 'code']));
        $this->assertCount(3, $parts);
        $this->assertContains(encoder::base64url(hash('sha256', $parts[1], true)), $claims->_sd);
        $disclosure = json_decode(base64_decode(strtr($parts[1], '-_', '+/')));
        $this->assertSame(['recipientname', 'Ada Lovelace'], array_slice($disclosure, 1));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Nothing is signed for credentials that are revoked, erased or changed, or without keys.
     */
    public function test_not_available(): void {
        global $DB;
        $issue = $this->create_credential();
        $read = fn(): \stdClass => $DB->get_record(ledger::TABLE, ['id' => $issue->id]);
        $this->assertTrue(export::is_available($read()));

        $DB->set_field(ledger::TABLE, 'timeexpires', 0, ['id' => $issue->id]);
        try {
            export::make((int) $issue->id, 'badge');
            $this->fail('A changed credential was signed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('damaged', $e->errorcode);
        }
        $DB->set_field(ledger::TABLE, 'timeexpires', $issue->timeexpires, ['id' => $issue->id]);

        ledger::erase((int) $issue->id);
        $this->assertFalse(export::is_available($read()));
        $other = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        ledger::revoke((int) $other->id, 'error');
        $this->expectExceptionMessage(get_string('error:noexport', 'tool_certledger'));
        export::make((int) $other->id, 'badge');
    }

    /**
     * Checks a proof the way a verifier does it, with the key from the document about the issuer.
     *
     * @param array $badge
     * @return bool
     */
    private function proof_is_valid(array $badge): bool {
        $methods = array_column(issuer::document('')['verificationMethod'], null, 'id');
        $this->assertSame('Multikey', $methods[$badge['proof']['verificationMethod']]['type']);
        $public = null;
        foreach (key_store::published() as $key) {
            if (issuer::method($key) === $badge['proof']['verificationMethod']) {
                $public = base64_decode(strtr($key->jwk['x'], '-_', '+/'));
            }
        }
        $proof = $badge['proof'];
        $value = substr($proof['proofValue'], 1);
        unset($badge['proof'], $proof['proofValue']);
        $data = hash('sha256', canonical_json::encode($proof, true), true)
            . hash('sha256', canonical_json::encode($badge, true), true);
        return sodium_crypto_sign_verify_detached($this->base58_decode($value), $data, $public);
    }

    /**
     * Reads base58.
     *
     * @param string $text
     * @return string 64 bytes
     */
    private function base58_decode(string $text): string {
        $bytes = array_fill(0, 64, 0);
        foreach (str_split($text) as $char) {
            $carry = strpos('123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz', $char);
            for ($i = 63; $i >= 0; $i--) {
                $carry += $bytes[$i] * 58;
                $bytes[$i] = $carry & 255;
                $carry >>= 8;
            }
        }
        return pack('C*', ...$bytes);
    }
}
