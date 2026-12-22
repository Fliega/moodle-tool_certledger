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

/**
 * The proof that a wallet has a key, to which the credential is then bound.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proof {
    /** @var string[] Curve by algorithm */
    public const ALGORITHMS = ['ES256' => 'P-256', 'EdDSA' => 'Ed25519'];

    /** @var int Seconds by which the clock of a wallet may be wrong, or the proof old */
    private const TOLERANCE = 600;

    /**
     * Checks a proof.
     *
     * @param string $jwt
     * @return string[] The public key as JSON Web Key
     * @throws problem
     */
    public static function check(string $jwt): array {
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $jwt)[0]), true);
        if (!is_array($header) || ($header['typ'] ?? null) !== 'openid4vci-proof+jwt') {
            throw new problem('invalid_proof', 'typ has to be openid4vci-proof+jwt');
        }
        $algorithm = is_string($header['alg'] ?? null) ? $header['alg'] : '';
        $jwk = self::public_key($header['jwk'] ?? null, $algorithm);
        $claims = self::claims($jwt, $jwk, $algorithm);
        if (($claims->aud ?? null) !== metadata::issuer()) {
            throw new problem('invalid_proof', 'aud has to be the credential issuer');
        }
        $now = \core\di::get(\core\clock::class)->time();
        if (!is_numeric($claims->iat ?? null) || $claims->iat < $now - self::TOLERANCE) {
            throw new problem('invalid_proof', 'iat is missing or too old');
        }
        if (!is_string($claims->nonce ?? null)) {
            throw new problem('invalid_proof', 'nonce is missing');
        }
        if (!nonce::is_valid($claims->nonce)) {
            throw new problem('invalid_nonce', 'Get a new nonce');
        }
        return $jwk;
    }

    /**
     * The key from the header, without anything that does not belong to it.
     *
     * @param mixed $jwk
     * @param string $algorithm
     * @return string[]
     * @throws problem
     */
    private static function public_key(mixed $jwk, string $algorithm): array {
        $curve = self::ALGORITHMS[$algorithm] ?? null;
        if (!$curve || !is_array($jwk) || ($jwk['crv'] ?? null) !== $curve) {
            throw new problem('invalid_proof', 'A jwk for ES256 (P-256) or EdDSA (Ed25519) is needed');
        }
        $key = ['kty' => $curve === 'P-256' ? 'EC' : 'OKP', 'crv' => $curve];
        foreach ($curve === 'P-256' ? ['x', 'y'] : ['x'] as $name) {
            // Both curves have numbers of 32 bytes.
            if (!is_string($jwk[$name] ?? null) || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $jwk[$name])) {
                throw new problem('invalid_proof', 'The jwk cannot be read');
            }
            $key[$name] = $jwk[$name];
        }
        return $key;
    }

    /**
     * Checks the signature.
     *
     * @param string $jwt
     * @param string[] $jwk
     * @param string $algorithm
     * @return \stdClass What was signed
     * @throws problem
     */
    private static function claims(string $jwt, array $jwk, string $algorithm): \stdClass {
        $previous = [JWT::$leeway, JWT::$timestamp];
        JWT::$leeway = self::TOLERANCE;
        JWT::$timestamp = \core\di::get(\core\clock::class)->time();
        try {
            return JWT::decode($jwt, JWK::parseKey($jwk, $algorithm));
        } catch (\Throwable) {
            // The library reports a wrong signature, a point that is not on the curve and broken JSON in different ways.
            throw new problem('invalid_proof', 'The signature or the time is not valid');
        } finally {
            [JWT::$leeway, JWT::$timestamp] = $previous;
        }
    }
}
