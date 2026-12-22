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
 * Reads and checks signatures in the Cryptographic Message Syntax. They can come from anyone.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signed_data {
    /** @var string[] Hash functions; older ones are not accepted */
    private const HASHES = [
        '2.16.840.1.101.3.4.2.1' => 'sha256',
        '2.16.840.1.101.3.4.2.2' => 'sha384',
        '2.16.840.1.101.3.4.2.3' => 'sha512',
    ];

    /** @var string[] Signature algorithms with their hash function; empty if it is named elsewhere */
    private const ALGORITHMS = [
        '1.2.840.113549.1.1.1' => '',
        '1.2.840.113549.1.1.11' => 'sha256',
        '1.2.840.113549.1.1.12' => 'sha384',
        '1.2.840.113549.1.1.13' => 'sha512',
        '1.2.840.10045.4.3.2' => 'sha256',
        '1.2.840.10045.4.3.3' => 'sha384',
        '1.2.840.10045.4.3.4' => 'sha512',
    ];

    /** @var der_node Kind of content */
    public readonly der_node $type;

    /** @var string|null Content, if it is included */
    public readonly ?string $content;

    /** @var certificate Certificate of the signer */
    public readonly certificate $certificate;

    /** @var string */
    public readonly string $signature;

    /** @var string Hash function of the content */
    private readonly string $hash;

    /** @var string Hash function of the signature */
    private readonly string $signaturehash;

    /** @var der_node|null Attributes that are signed */
    private readonly ?der_node $signed;

    /** @var der_node|null Attributes that are not signed */
    private readonly ?der_node $unsigned;

    /**
     * Reads a signature.
     *
     * @param string $der
     * @throws \UnexpectedValueException If it cannot be read, or uses something this class does not know
     */
    public function __construct(string $der) {
        $root = der_node::parse($der);
        if (!$root->child(0)->is_oid(cms::SIGNED_DATA)) {
            throw new \UnexpectedValueException('Not a signature');
        }
        $data = $root->child(1, 0xa0)->child(0, der::SEQUENCE);
        $parts = $data->children();
        $encapsulated = $data->child(2, der::SEQUENCE);
        $this->type = $encapsulated->child(0, der::OID);
        $this->content = count($encapsulated->children()) > 1
            ? $encapsulated->child(1, 0xa0)->child(0, der::OCTETS)->content : null;

        $signers = end($parts)->children();
        if (count($signers) !== 1) {
            throw new \UnexpectedValueException('There has to be one signer');
        }
        $fields = $signers[0]->children();
        $this->signed = ($fields[3]->tag ?? null) === 0xa0 ? array_splice($fields, 3, 1)[0] : null;
        if (count($fields) < 5) {
            throw new \UnexpectedValueException('Something is missing');
        }
        $this->hash = self::lookup(self::HASHES, $fields[2]);
        $this->signaturehash = self::lookup(self::ALGORITHMS, $fields[3]) ?: $this->hash;
        $this->signature = $fields[4]->content;
        $this->unsigned = ($fields[5]->tag ?? null) === 0xa1 ? $fields[5] : null;
        $this->certificate = self::find_certificate($parts[3] ?? null, $fields[1]);
    }

    /**
     * Whether the signature belongs to the content and to the certificate.
     *
     * @param string $content
     * @return bool
     * @throws \UnexpectedValueException
     */
    public function matches(string $content): bool {
        $data = $content;
        if ($this->signed) {
            $digest = self::attribute($this->signed, cms::MESSAGE_DIGEST);
            $type = self::attribute($this->signed, cms::CONTENT_TYPE);
            if (
                !$digest || !hash_equals(hash($this->hash, $content, true), $digest->content)
                || $type?->raw !== $this->type->raw || !$this->certificate_matches()
            ) {
                return false;
            }
            $data = der::element(der::SET, $this->signed->content);
        }
        return openssl_verify($data, $this->signature, $this->certificate->pem(), $this->signaturehash) === 1;
    }

    /**
     * The time stamp token of the signature.
     *
     * @return string|null
     * @throws \UnexpectedValueException
     */
    public function time_stamp_token(): ?string {
        return $this->unsigned ? self::attribute($this->unsigned, cms::TIME_STAMP_TOKEN)?->raw : null;
    }

    /**
     * Whether the certificate is the one that the signature names, if it names one.
     *
     * @return bool
     */
    private function certificate_matches(): bool {
        $reference = self::attribute($this->signed, cms::SIGNING_CERTIFICATE);
        if (!$reference) {
            return true;
        }
        $parts = $reference->child(0)->child(0)->children();
        // SHA-256 is left out, as it is the default.
        $hash = ($parts[0]->tag ?? null) === der::SEQUENCE ? self::lookup(self::HASHES, array_shift($parts)) : 'sha256';
        return $parts && hash_equals(hash($hash, $this->certificate->der, true), $parts[0]->content);
    }

    /**
     * Value of an attribute.
     *
     * @param der_node $attributes
     * @param string $oid
     * @return der_node|null
     */
    private static function attribute(der_node $attributes, string $oid): ?der_node {
        foreach ($attributes->children() as $attribute) {
            if ($attribute->child(0)->is_oid($oid)) {
                return $attribute->child(1, der::SET)->child(0);
            }
        }
        return null;
    }

    /**
     * Finds an algorithm.
     *
     * @param string[] $known Names by object identifier
     * @param der_node $algorithm
     * @return string
     * @throws \UnexpectedValueException
     */
    private static function lookup(array $known, der_node $algorithm): string {
        foreach ($known as $oid => $name) {
            if ($algorithm->child(0)->is_oid($oid)) {
                return $name;
            }
        }
        throw new \UnexpectedValueException('Unknown algorithm');
    }

    /**
     * Finds the certificate of the signer.
     *
     * @param der_node|null $certificates
     * @param der_node $signer Issuer and number of the certificate, or name of its key
     * @return certificate
     * @throws \UnexpectedValueException
     */
    private static function find_certificate(?der_node $certificates, der_node $signer): certificate {
        foreach ($certificates?->tag === 0xa0 ? $certificates->children() : [] as $node) {
            if ($node->tag !== der::SEQUENCE) {
                continue;
            }
            $certificate = certificate::from_der($node->raw);
            $bykey = $signer->tag === 0x80 && $signer->content !== '' && $signer->content === $certificate->key_id();
            if ($bykey || $signer->raw === $certificate->issuerandserial) {
                return $certificate;
            }
        }
        throw new \UnexpectedValueException('The certificate of the signer is missing');
    }
}
