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

namespace tool_certledger\local\oid4vci;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use tool_certledger\local\ledger;
use tool_certledger\local\signing\encoder;
use tool_certledger\local\signing\issuer;
use tool_certledger\local\signing\signing_key;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\oid4vci\endpoint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\oid4vci\offers::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\oid4vci\proof::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\oid4vci\nonce::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\oid4vci\metadata::class)]
/**
 * Tests for the requests of digital identity wallets.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\oid4vci\endpoint
 * @covers     \tool_certledger\local\oid4vci\offers
 * @covers     \tool_certledger\local\oid4vci\proof
 * @covers     \tool_certledger\local\oid4vci\nonce
 * @covers     \tool_certledger\local\oid4vci\metadata
 */
final class endpoint_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $issue;

    /**
     * Every test has a credential for Ada and a site that issues to wallets.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $generator->use_digital_wallets();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $this->issue = $generator->create_credential(['userid' => $user->id]);
    }

    /**
     * What a wallet reads from the QR code.
     *
     * @param string $url
     * @return array
     */
    private function read_offer(string $url): array {
        $this->assertStringStartsWith('openid-credential-offer://?credential_offer=', $url);
        parse_str(explode('?', $url, 2)[1], $params);
        return json_decode($params['credential_offer'], true);
    }

    /**
     * Asks for a token.
     *
     * @param string $code
     * @param string $pin
     * @return array
     */
    private function ask_token(string $code, string $pin): array {
        $fields = ['grant_type' => metadata::GRANT, 'pre-authorized_code' => $code, 'tx_code' => $pin];
        return endpoint::answer('token', 'POST', http_build_query($fields, '', '&'), '');
    }

    /**
     * Makes an offer and gets a token for it.
     *
     * @return string
     */
    private function get_token(): string {
        $offer = offers::create($this->issue);
        $code = $this->read_offer($offer['url'])['grants'][metadata::GRANT]['pre-authorized_code'];
        return $this->ask_token($code, $offer['pin'])['access_token'];
    }

    /**
     * Asks for the credential.
     *
     * @param string $token
     * @param array $request
     * @return array
     */
    private function ask_credential(string $token, array $request): array {
        $request += ['credential_configuration_id' => metadata::CONFIGURATION];
        return endpoint::answer('credential', 'POST', json_encode($request), "Bearer {$token}");
    }

    /**
     * Signs a proof the way a wallet does it.
     *
     * @param signing_key $key
     * @param array $claims That differ from a good proof; null leaves one out
     * @param array $header The same for the header
     * @return string
     */
    private function prove(signing_key $key, array $claims = [], array $header = []): string {
        $time = \core\di::get(\core\clock::class)->time();
        $claims += ['aud' => metadata::issuer(), 'iat' => $time, 'nonce' => $this->ask_nonce()];
        $header += ['typ' => 'openid4vci-proof+jwt', 'alg' => $key->algorithm, 'jwk' => $key->jwk];
        $data = implode('.', array_map(
            fn(array $part): string => encoder::base64url(json_encode(array_filter($part, fn($value): bool => $value !== null))),
            [$header, $claims]
        ));
        return $data . '.' . encoder::base64url($key->sign($data));
    }

    /**
     * Asks for a nonce.
     *
     * @return string
     */
    private function ask_nonce(): string {
        return endpoint::answer('nonce', 'POST', '', '')['c_nonce'];
    }

    /**
     * The error with which a request ends.
     *
     * @param callable $request
     * @return string
     */
    private function error_of(callable $request): string {
        try {
            $request();
        } catch (problem $e) {
            // The standard allows only these characters.
            $this->assertMatchesRegularExpression('/^[\x20-\x21\x23-\x5b\x5d-\x7e]+$/D', $e->description);
            return $e->error;
        }
        return '';
    }

    /**
     * Keys that wallets use.
     *
     * @return array
     */
    public static function algorithm_provider(): array {
        return ['P-256' => [signing_key::ES256], 'Ed25519' => [signing_key::EDDSA]];
    }

    /**
     * A wallet gets a credential that is bound to its key and has all details to choose from.
     *
     * @dataProvider algorithm_provider
     * @param string $algorithm
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('algorithm_provider')]
    public function test_whole_flow(string $algorithm): void {
        global $DB;
        $offer = offers::create($this->issue);
        $content = $this->read_offer($offer['url']);
        $metadata = endpoint::answer('credentials', 'GET', '', '');
        $this->assertSame($metadata['credential_issuer'], $content['credential_issuer']);
        $configuration = $metadata['credential_configurations_supported'][$content['credential_configuration_ids'][0]];
        $this->assertSame('dc+sd-jwt', $configuration['format']);
        $grant = $content['grants'][metadata::GRANT];
        $this->assertSame(strlen($offer['pin']), $grant['tx_code']['length']);
        $this->assertSame(metadata::issuer(), endpoint::answer('authorization', 'GET', '', '')['issuer']);

        $answer = $this->ask_token($grant['pre-authorized_code'], $offer['pin']);
        $this->assertSame('Bearer', $answer['token_type']);
        $key = signing_key::generate($algorithm);
        $request = ['proofs' => ['jwt' => [$this->prove($key)]]];
        $credential = $this->ask_credential($answer['access_token'], $request)['credentials'][0]['credential'];

        $parts = explode('~', $credential);
        $header = new \stdClass();
        $claims = JWT::decode($parts[0], JWK::parseKeySet(issuer::document('jwks')), $header);
        $this->assertSame(['ES256', 'dc+sd-jwt'], [$header->alg, $header->typ]);
        $this->assertEquals($key->jwk, (array) $claims->cnf->jwk);
        $this->assertSame($configuration['vct'], $claims->vct);
        $this->assertCount(4, $parts);
        $names = [];
        foreach (array_slice($parts, 1, 2) as $disclosure) {
            $this->assertContains(encoder::base64url(hash('sha256', $disclosure, true)), $claims->_sd);
            [, $name, $value] = json_decode(base64_decode(strtr($disclosure, '-_', '+/')));
            $names[$name] = $value;
        }
        $this->assertSame('Ada Lovelace', $names['recipientname']);

        $this->assertSame(0, $DB->count_records(offers::TABLE));
        $this->assertSame([], verifier::check_ledger());
        $again = ['proofs' => ['jwt' => [$this->prove($key)]]];
        $this->assertSame('invalid_token', $this->error_of(fn() => $this->ask_credential($answer['access_token'], $again)));
    }

    /**
     * A code works once, with its PIN, for some minutes, and only the last one.
     */
    public function test_token(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $make = function (): array {
            $offer = offers::create($this->issue);
            return [$this->read_offer($offer['url'])['grants'][metadata::GRANT]['pre-authorized_code'], $offer['pin']];
        };
        $error = fn(string $code, string $pin): string => $this->error_of(fn() => $this->ask_token($code, $pin));
        $first = $make();
        [$code, $pin] = $make();
        $this->assertSame('invalid_grant', $error(...$first));
        $this->assertStringNotContainsString($code, json_encode($DB->get_records(offers::TABLE)));

        $wrong = $pin === '000000' ? '000001' : '000000';
        for ($i = 1; $i < offers::ATTEMPTS; $i++) {
            $this->assertSame('invalid_grant', $error($code, $wrong));
        }
        $this->assertSame('', $error($code, $pin));
        $this->assertSame('invalid_grant', $error($code, $pin));

        [$code, $pin] = $make();
        $wrong = $pin === '000000' ? '000001' : '000000';
        for ($i = 0; $i < offers::ATTEMPTS; $i++) {
            $error($code, $wrong);
        }
        $this->assertSame('invalid_grant', $error($code, $pin));

        [$code, $pin] = $make();
        $this->assertSame('invalid_request', $error($code, ''));
        $password = fn(): array => endpoint::answer('token', 'POST', 'grant_type=password', '');
        $this->assertSame('unsupported_grant_type', $this->error_of($password));
        $clock->bump(offers::LIFETIME + 1);
        $this->assertSame('invalid_grant', $error($code, $pin));
        offers::clean();
        $this->assertSame(0, $DB->count_records(offers::TABLE));
    }

    /**
     * Requests for a credential that are wrong in one way or another do not use up the token.
     */
    public function test_wrong_requests(): void {
        $token = $this->get_token();
        $key = signing_key::generate(signing_key::ES256);
        $other = signing_key::generate(signing_key::ES256);
        $private = signing_key::generate(signing_key::RS256);
        $time = \core\di::get(\core\clock::class)->time();
        $proof = fn(string $jwt): array => ['proofs' => ['jwt' => [$jwt]]];
        $foreign = encoder::base64url(\core\encryption::encrypt((string) $time));
        $requests = [
            [['credential_configuration_id' => 'x'], 'unknown_credential_configuration'],
            [['credential_identifier' => 'x'], 'unknown_credential_identifier'],
            [['credential_response_encryption' => []], 'invalid_encryption_parameters'],
            [[], 'invalid_proof'],
            [['proofs' => 'x'], 'invalid_proof'],
            [['proofs' => ['jwt' => 'x']], 'invalid_proof'],
            [['proofs' => ['jwt' => [$this->prove($key), $this->prove($other)]]], 'invalid_proof'],
            [$proof('x'), 'invalid_proof'],
            [$proof($this->prove($key, ['aud' => 'https://example.com'])), 'invalid_proof'],
            [$proof($this->prove($key, ['iat' => $time - DAYSECS])), 'invalid_proof'],
            [$proof($this->prove($key, ['iat' => $time + DAYSECS])), 'invalid_proof'],
            [$proof($this->prove($key, ['iat' => null])), 'invalid_proof'],
            [$proof($this->prove($key, ['nonce' => null])), 'invalid_proof'],
            [$proof($this->prove($key, ['nonce' => 'x'])), 'invalid_nonce'],
            [$proof($this->prove($key, ['nonce' => $foreign])), 'invalid_nonce'],
            [$proof($this->prove($key, [], ['typ' => 'JWT'])), 'invalid_proof'],
            [$proof($this->prove($key, [], ['jwk' => null])), 'invalid_proof'],
            [$proof($this->prove($key, [], ['jwk' => $other->jwk])), 'invalid_proof'],
            [$proof($this->prove($key, [], ['jwk' => ['x' => ['a']] + $key->jwk])), 'invalid_proof'],
            [$proof($this->prove($key, [], ['alg' => 'none'])), 'invalid_proof'],
            [$proof($this->prove($key, [], ['alg' => 'HS256'])), 'invalid_proof'],
            [$proof($this->prove($private)), 'invalid_proof'],
        ];
        foreach ($requests as $i => [$request, $expected]) {
            $this->assertSame($expected, $this->error_of(fn() => $this->ask_credential($token, $request)), "Request {$i}");
        }
        $answer = fn(string $body, string $header): string => $this->error_of(
            fn() => endpoint::answer('credential', 'POST', $body, $header)
        );
        $this->assertSame('invalid_credential_request', $answer('x', "Bearer {$token}"));
        $this->assertSame('invalid_token', $answer('{}', ''));
        $this->assertSame('invalid_token', $answer('{}', 'Bearer x'));
        $this->assertSame('', $this->error_of(fn() => $this->ask_credential($token, $proof($this->prove($key)))));
    }

    /**
     * A nonce is good for some minutes.
     */
    public function test_nonce(): void {
        $clock = $this->mock_clock_with_frozen();
        $nonce = $this->ask_nonce();
        $clock->bump(nonce::LIFETIME);
        $this->assertTrue(nonce::is_valid($nonce));
        $clock->bump(1);
        $this->assertFalse(nonce::is_valid($nonce));
        $this->assertFalse(nonce::is_valid(''));
    }

    /**
     * A credential that is revoked or erased after the offer does not reach the wallet.
     */
    public function test_revoked_in_the_meantime(): void {
        global $DB;
        $token = $this->get_token();
        ledger::revoke((int) $this->issue->id, 'error');
        $request = ['proofs' => ['jwt' => [$this->prove(signing_key::generate(signing_key::ES256))]]];
        $this->assertSame('credential_request_denied', $this->error_of(fn() => $this->ask_credential($token, $request)));

        $this->issue = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential();
        $this->get_token();
        $this->assertSame(1, $DB->count_records(offers::TABLE));
        ledger::erase((int) $this->issue->id);
        $this->assertSame(0, $DB->count_records(offers::TABLE));
        $this->expectExceptionMessage(get_string('error:nowallet', 'tool_certledger'));
        offers::create($DB->get_record(ledger::TABLE, ['id' => $this->issue->id]));
    }

    /**
     * Without the setting there is nothing, and changes need POST.
     */
    public function test_addresses(): void {
        $this->assertSame('not_found', $this->error_of(fn() => endpoint::answer('', 'GET', '', '')));
        $this->assertSame('invalid_request', $this->error_of(fn() => endpoint::answer('nonce', 'GET', '', '')));
        set_config('oid4vci', 0, 'tool_certledger');
        $this->assertSame('not_found', $this->error_of(fn() => endpoint::answer('credentials', 'GET', '', '')));
    }

    /**
     * The test finds out whether the web server leads the fixed addresses here.
     */
    public function test_unreachable(): void {
        $addresses = metadata::fixed_addresses();
        $this->assertSame([
            'credentials' => 'https://www.example.com/.well-known/openid-credential-issuer'
                . '/moodle/admin/tool/certledger/oid4vci.php',
            'authorization' => 'https://www.example.com/.well-known/oauth-authorization-server'
                . '/moodle/admin/tool/certledger/oid4vci.php',
        ], $addresses);
        // The last one that is prepared is the first one that is used.
        \curl::mock_response(json_encode(metadata::authorization()));
        \curl::mock_response(json_encode(metadata::credentials()));
        $this->assertNull(metadata::unreachable());
        \curl::mock_response('<html></html>');
        \curl::mock_response(json_encode(metadata::credentials()));
        $this->assertSame($addresses['authorization'], metadata::unreachable());
    }
}
