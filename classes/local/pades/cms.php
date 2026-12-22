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

namespace tool_certledger\local\pades;

/**
 * Writes signatures in the Cryptographic Message Syntax (RFC 5652), with the attributes that CAdES and PAdES ask for.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cms {
    /** @var string */
    public const SIGNED_DATA = '1.2.840.113549.1.7.2';

    /** @var string */
    public const DATA = '1.2.840.113549.1.7.1';

    /** @var string */
    public const CONTENT_TYPE = '1.2.840.113549.1.9.3';

    /** @var string */
    public const MESSAGE_DIGEST = '1.2.840.113549.1.9.4';

    /** @var string Which certificate belongs to the signature */
    public const SIGNING_CERTIFICATE = '1.2.840.113549.1.9.16.2.47';

    /** @var string */
    public const TIME_STAMP_TOKEN = '1.2.840.113549.1.9.16.2.14';

    /** @var string */
    public const SHA256 = '2.16.840.1.101.3.4.2.1';

    /** @var string */
    public const RSA_SHA256 = '1.2.840.113549.1.1.11';

    /** @var string */
    public const ECDSA_SHA256 = '1.2.840.10045.4.3.2';

    /**
     * Makes a signature.
     *
     * @param signer $signer
     * @param string $digest SHA-256 of the content
     * @param callable|null $stamp Gets the signature and returns a time stamp token for it
     * @param string $type Kind of content
     * @param string|null $content Included in the result unless it is null
     * @return string
     */
    public static function make(
        signer $signer,
        string $digest,
        ?callable $stamp = null,
        string $type = self::DATA,
        ?string $content = null,
    ): string {
        $attributes = [
            self::attribute(self::CONTENT_TYPE, der::oid($type)),
            self::attribute(self::MESSAGE_DIGEST, der::octets($digest)),
            self::attribute(self::SIGNING_CERTIFICATE, self::signing_certificate($signer->certificate)),
        ];
        // The signature is over a set, but inside of the result the same bytes have another type.
        $set = der::set(...$attributes);
        $signature = $signer->sign($set);
        $rsa = $signer->certificate->key_type() === OPENSSL_KEYTYPE_RSA;
        $signerinfo = der::sequence(
            der::integer("\1"),
            $signer->certificate->issuerandserial,
            der::algorithm(self::SHA256),
            der::tagged(0, der_node::parse($set)->content),
            $rsa ? der::algorithm(self::RSA_SHA256, true) : der::algorithm(self::ECDSA_SHA256),
            der::octets($signature),
            $stamp ? der::tagged(1, self::attribute(self::TIME_STAMP_TOKEN, $stamp($signature))) : ''
        );
        $certificates = array_map(fn(certificate $one): string => $one->der, [$signer->certificate, ...$signer->chain]);
        return der::sequence(der::oid(self::SIGNED_DATA), der::tagged(0, der::sequence(
            der::integer($type === self::DATA ? "\1" : "\3"),
            der::set(der::algorithm(self::SHA256)),
            der::sequence(der::oid($type), $content === null ? '' : der::tagged(0, der::octets($content))),
            der::tagged(0, implode('', $certificates)),
            der::set($signerinfo)
        )));
    }

    /**
     * An attribute with one value.
     *
     * @param string $oid
     * @param string $value
     * @return string
     */
    private static function attribute(string $oid, string $value): string {
        return der::sequence(der::oid($oid), der::set($value));
    }

    /**
     * The reference to the certificate (RFC 5035), so that nobody can put another one with the same key in its place.
     *
     * @param certificate $certificate
     * @return string
     */
    private static function signing_certificate(certificate $certificate): string {
        return der::sequence(der::sequence(der::sequence(der::octets(hash('sha256', $certificate->der, true)))));
    }
}
