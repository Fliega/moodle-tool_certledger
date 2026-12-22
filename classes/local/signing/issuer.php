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

/**
 * What the public has to know about the site to check a signature. The address of the site is its identity.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issuer {
    /**
     * Identity of the issuer, which is also the address of its keys.
     *
     * @return string
     */
    public static function id(): string {
        return self::url([]);
    }

    /**
     * Type of the SD-JWT credentials, which is also the address of its description.
     *
     * @return string
     */
    public static function credential_type(): string {
        return self::url(['view' => 'type']);
    }

    /**
     * Address of a public key as JSON Web Key.
     *
     * @param signing_key $key
     * @return string
     */
    public static function jwk_url(signing_key $key): string {
        return self::url(['view' => 'jwk', 'kid' => $key->id()]);
    }

    /**
     * Name of a public key in the document about the issuer.
     *
     * @param signing_key $key
     * @return string
     */
    public static function method(signing_key $key): string {
        return self::id() . '#' . $key->id();
    }

    /**
     * A public document.
     *
     * @param string $view Empty, jwks, jwk, metadata or type
     * @param string $kid For jwk only
     * @return array|null Null if there is no such document
     */
    public static function document(string $view, string $kid = ''): ?array {
        return match ($view) {
            '' => self::controller(),
            'jwks' => self::jwks(),
            'jwk' => array_column(self::jwks()['keys'], null, 'kid')[$kid] ?? null,
            'metadata' => ['issuer' => self::id(), 'jwks' => self::jwks()],
            'type' => [
                'vct' => self::credential_type(),
                'name' => 'Training credential',
                'description' => 'Issued by tool_certledger for Moodle. The recipient decides whether to show name and user id.',
            ],
            default => null,
        };
    }

    /**
     * The issuer and its keys, as in Controlled Identifiers 1.0.
     *
     * @return array
     */
    private static function controller(): array {
        $methods = array_map(fn(signing_key $key): array => [
            'id' => self::method($key),
            'controller' => self::id(),
        ] + ($key->algorithm === signing_key::EDDSA
            ? ['type' => 'Multikey', 'publicKeyMultibase' => $key->multikey()]
            : ['type' => 'JsonWebKey', 'publicKeyJwk' => $key->public_jwk()]), key_store::published());
        return [
            '@context' => ['https://www.w3.org/ns/cid/v1'],
            'id' => self::id(),
            'verificationMethod' => $methods,
            'assertionMethod' => array_column($methods, 'id'),
        ];
    }

    /**
     * The keys as JSON Web Key Set.
     *
     * @return array
     */
    private static function jwks(): array {
        return ['keys' => array_map(fn(signing_key $key): array => $key->public_jwk(), key_store::published())];
    }

    /**
     * Address of the page with the documents.
     *
     * @param array $params
     * @return string
     */
    private static function url(array $params): string {
        return (new \moodle_url('/admin/tool/certledger/issuer.php', $params))->out(false);
    }
}
