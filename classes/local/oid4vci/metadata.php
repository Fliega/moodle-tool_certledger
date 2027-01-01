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

use tool_certledger\local\signing\issuer;
use tool_certledger\local\signing\sd_jwt;
use tool_certledger\local\signing\signing_key;
use tool_certledger\local\site_language;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');

/**
 * What wallets have to know about this site before they can get a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metadata {
    /** @var string Name of the only kind of credential that wallets can get here */
    public const CONFIGURATION = 'training_credential';

    /** @var string */
    public const GRANT = 'urn:ietf:params:oauth:grant-type:pre-authorized_code';

    /** @var int Seconds to wait for an answer */
    private const TIMEOUT = 10;

    /**
     * Identity of the site for wallets.
     *
     * @return string
     */
    public static function issuer(): string {
        return self::url();
    }

    /**
     * The document about the credentials (OpenID for Verifiable Credential Issuance 1.0, section 12.2).
     *
     * @return array
     */
    public static function credentials(): array {
        global $SITE;
        return site_language::run(function () use ($SITE): array {
            $locale = str_replace('_', '-', current_language());
            $claims = array_map(fn(string $name): array => [
                'path' => [$name],
                'display' => [['name' => get_string("wallet:{$name}", 'tool_certledger'), 'locale' => $locale]],
            ], [...sd_jwt::CLAIMS, 'achievement', 'issuer_name']);
            return [
                'credential_issuer' => self::issuer(),
                'credential_endpoint' => self::url('credential'),
                'nonce_endpoint' => self::url('nonce'),
                'display' => [[
                    'name' => \tool_certledger\local\sharing::plain($SITE->fullname),
                    'locale' => $locale,
                ]],
                'credential_configurations_supported' => [self::CONFIGURATION => [
                    'format' => 'dc+sd-jwt',
                    'vct' => issuer::credential_type(),
                    'cryptographic_binding_methods_supported' => ['jwk'],
                    'credential_signing_alg_values_supported' => [signing_key::ES256],
                    'proof_types_supported' => [
                        'jwt' => ['proof_signing_alg_values_supported' => array_keys(proof::ALGORITHMS)],
                    ],
                    'credential_metadata' => [
                        'display' => [['name' => get_string('wallet:type', 'tool_certledger'), 'locale' => $locale]],
                        'claims' => $claims,
                    ],
                ]],
            ];
        });
    }

    /**
     * The document about access (RFC 8414).
     *
     * @return array
     */
    public static function authorization(): array {
        return [
            'issuer' => self::issuer(),
            'token_endpoint' => self::url('token'),
            'grant_types_supported' => [self::GRANT],
            'token_endpoint_auth_methods_supported' => ['none'],
            'pre-authorized_grant_anonymous_access_supported' => true,
        ];
    }

    /**
     * Where wallets look for the two documents. The web server has to be set up for this, as a plugin cannot answer there.
     *
     * @return string[] By name of the action that has the document
     */
    public static function fixed_addresses(): array {
        $url = new \moodle_url(self::issuer());
        $host = $url->get_scheme() . '://' . $url->get_host() . ($url->get_port() ? ':' . $url->get_port() : '');
        $path = $url->get_path();
        return [
            'credentials' => "{$host}/.well-known/openid-credential-issuer{$path}",
            'authorization' => "{$host}/.well-known/oauth-authorization-server{$path}",
        ];
    }

    /**
     * Opens both documents the way a wallet does.
     *
     * @return string|null The address that does not work, null if both do
     */
    public static function unreachable(): ?string {
        $names = ['credentials' => 'credential_issuer', 'authorization' => 'issuer'];
        foreach (self::fixed_addresses() as $action => $address) {
            $curl = new \curl();
            $answer = $curl->get($address, [], [
                'CURLOPT_CONNECTTIMEOUT' => self::TIMEOUT,
                'CURLOPT_TIMEOUT' => self::TIMEOUT,
                // Moodle does not check certificates by itself, but wallets do.
                'CURLOPT_SSL_VERIFYPEER' => 1,
                'CURLOPT_SSL_VERIFYHOST' => 2,
            ]);
            $document = $curl->get_errno() ? null : json_decode((string) $answer, true);
            if (!is_array($document) || ($document[$names[$action]] ?? null) !== self::issuer()) {
                return $address;
            }
        }
        return null;
    }

    /**
     * Address of the page for wallets.
     *
     * @param string $action
     * @return string
     */
    private static function url(string $action = ''): string {
        $params = $action === '' ? [] : ['action' => $action];
        return (new \moodle_url('/admin/tool/certledger/oid4vci.php', $params))->out(false);
    }
}
