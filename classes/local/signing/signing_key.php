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

use tool_certledger\local\canonical_json;
use tool_certledger\local\pades\der_node;

/**
 * A key pair of the site. The private part is encrypted, and gone once the key is no longer in use.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signing_key {
    /** @var string Ed25519, for all formats but the JWT of Open Badges */
    public const EDDSA = 'EdDSA';

    /** @var string RSA, the one algorithm that every verifier of Open Badges has to know */
    public const RS256 = 'RS256';

    /** @var string Elliptic curve P-256, the one algorithm that every wallet has to know */
    public const ES256 = 'ES256';

    /** @var string[] */
    public const ALGORITHMS = [self::EDDSA, self::RS256, self::ES256];

    /** @var int */
    private const RSA_BITS = 2048;

    /**
     * Constructor.
     *
     * @param string $algorithm
     * @param string[] $jwk Public key as JSON Web Key
     * @param string|null $secret Encrypted private key
     */
    public function __construct(
        /** @var string */
        public readonly string $algorithm,
        /** @var string[] */
        public readonly array $jwk,
        /** @var string|null */
        public readonly ?string $secret,
    ) {
    }

    /**
     * Creates a key pair.
     *
     * @param string $algorithm
     * @return self
     * @throws \moodle_exception
     */
    public static function generate(string $algorithm): self {
        if ($algorithm === self::EDDSA) {
            $pair = sodium_crypto_sign_keypair();
            return self::from_ed25519(sodium_crypto_sign_secretkey($pair));
        }
        $key = openssl_pkey_new($algorithm === self::ES256
            ? ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']
            : ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => self::RSA_BITS]);
        if (!$key || !openssl_pkey_export($key, $pem)) {
            throw new \moodle_exception('error:key', 'tool_certledger', '', null, (string) openssl_error_string());
        }
        $details = openssl_pkey_get_details($key);
        if ($algorithm === self::ES256) {
            $jwk = ['kty' => 'EC', 'crv' => 'P-256'] + array_map(
                fn(string $number): string => encoder::base64url(self::pad($number)),
                ['x' => $details['ec']['x'], 'y' => $details['ec']['y']]
            );
        } else {
            $rsa = $details['rsa'];
            $jwk = ['kty' => 'RSA', 'n' => encoder::base64url($rsa['n']), 'e' => encoder::base64url($rsa['e'])];
        }
        return new self($algorithm, $jwk, \core\encryption::encrypt($pem));
    }

    /**
     * Takes an existing Ed25519 key.
     *
     * @param string $secret 64 bytes, as libsodium has it
     * @return self
     */
    public static function from_ed25519(string $secret): self {
        $public = sodium_crypto_sign_publickey_from_secretkey($secret);
        $jwk = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => encoder::base64url($public)];
        return new self(self::EDDSA, $jwk, \core\encryption::encrypt(base64_encode($secret)));
    }

    /**
     * Name of the key: its thumbprint as in RFC 7638, so a name cannot belong to two keys.
     *
     * @return string
     */
    public function id(): string {
        return encoder::base64url(hash('sha256', canonical_json::encode($this->jwk), true));
    }

    /**
     * The public key with name and purpose, for a key set.
     *
     * @return string[]
     */
    public function public_jwk(): array {
        return $this->jwk + ['kid' => $this->id(), 'alg' => $this->algorithm, 'use' => 'sig'];
    }

    /**
     * The public Ed25519 key as Multikey.
     *
     * @return string
     */
    public function multikey(): string {
        return encoder::multibase58("\xed\x01" . base64_decode(strtr($this->jwk['x'], '-_', '+/')));
    }

    /**
     * Signs data.
     *
     * @param string $data
     * @return string
     * @throws \moodle_exception If the key cannot be read, for example because the site was moved without its secret folder
     */
    public function sign(string $data): string {
        $secret = $this->secret === null ? '' : \core\encryption::decrypt($this->secret);
        if ($secret === '') {
            throw new \moodle_exception('error:nokey', 'tool_certledger');
        }
        if ($this->algorithm === self::EDDSA) {
            return sodium_crypto_sign_detached($data, base64_decode($secret));
        }
        if (!openssl_sign($data, $signature, $secret, OPENSSL_ALGO_SHA256)) {
            throw new \moodle_exception('error:key', 'tool_certledger', '', null, (string) openssl_error_string());
        }
        if ($this->algorithm === self::ES256) {
            // OpenSSL returns two numbers in DER, but a JWT has them one after the other in 32 bytes each.
            [$r, $s] = der_node::parse($signature)->children();
            return self::pad($r->content) . self::pad($s->content);
        }
        return $signature;
    }

    /**
     * Brings a number of the curve P-256 to its full length.
     *
     * @param string $number
     * @return string 32 bytes
     */
    private static function pad(string $number): string {
        return str_pad(ltrim($number, "\0"), 32, "\0", STR_PAD_LEFT);
    }
}
