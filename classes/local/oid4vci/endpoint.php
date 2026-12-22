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

/**
 * Answers the requests of wallets (OpenID for Verifiable Credential Issuance 1.0, pre-authorized code flow).
 *
 * Wallets have no session and no account here: a code, a PIN and a token take their place.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class endpoint {
    /** @var string[] Actions that need POST */
    private const CHANGES = ['nonce', 'token', 'credential'];

    /**
     * Answers a request.
     *
     * @param string $action
     * @param string $method GET or POST
     * @param string $body
     * @param string $authorization Header of this name
     * @return array
     * @throws problem
     */
    public static function answer(string $action, string $method, string $body, string $authorization): array {
        if (!offers::is_enabled()) {
            throw new problem('not_found', 'This site does not issue to wallets', 404);
        }
        if (in_array($action, self::CHANGES, true) && $method !== 'POST') {
            throw new problem('invalid_request', 'Use POST', 405);
        }
        return match ($action) {
            'credentials' => metadata::credentials(),
            'authorization' => metadata::authorization(),
            'nonce' => ['c_nonce' => nonce::create()],
            'token' => self::token($body),
            'credential' => self::credential($body, $authorization),
            default => throw new problem('not_found', 'There is no such address', 404),
        };
    }

    /**
     * Exchanges code and PIN for a token.
     *
     * @param string $body Fields of a form
     * @return array
     * @throws problem
     */
    private static function token(string $body): array {
        parse_str($body, $fields);
        if (($fields['grant_type'] ?? null) !== metadata::GRANT) {
            throw new problem('unsupported_grant_type', 'Only the pre-authorized code is supported');
        }
        foreach (['pre-authorized_code', 'tx_code'] as $name) {
            if (!is_string($fields[$name] ?? null) || $fields[$name] === '') {
                throw new problem('invalid_request', "{$name} is missing");
            }
        }
        return [
            'access_token' => offers::redeem($fields['pre-authorized_code'], $fields['tx_code']),
            'token_type' => 'Bearer',
            'expires_in' => offers::TOKEN_LIFETIME,
        ];
    }

    /**
     * Hands over the credential.
     *
     * @param string $body JSON
     * @param string $authorization
     * @return array
     * @throws problem
     */
    private static function credential(string $body, string $authorization): array {
        $token = preg_match('/^Bearer +(\S+)$/i', trim($authorization), $matches) ? $matches[1] : '';
        if ($token === '' || !offers::is_token($token)) {
            throw new problem('invalid_token', 'The token is unknown, was used or has expired', 401);
        }
        $request = json_decode($body, true);
        if (!is_array($request)) {
            throw new problem('invalid_credential_request', 'The request is not JSON');
        }
        if (isset($request['credential_identifier'])) {
            throw new problem('unknown_credential_identifier', 'Use credential_configuration_id');
        }
        if (($request['credential_configuration_id'] ?? null) !== metadata::CONFIGURATION) {
            throw new problem('unknown_credential_configuration', 'Use the one from the offer');
        }
        if (isset($request['credential_response_encryption'])) {
            throw new problem('invalid_encryption_parameters', 'Encrypted answers are not supported');
        }
        $proofs = $request['proofs']['jwt'] ?? null;
        $proof = is_array($proofs) && count($proofs) === 1 ? reset($proofs) : null;
        if (!is_string($proof)) {
            throw new problem('invalid_proof', 'Exactly one proof of the type jwt is needed');
        }
        return ['credentials' => [['credential' => offers::collect($token, proof::check($proof))]]];
    }
}
