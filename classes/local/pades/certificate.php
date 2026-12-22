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
 * An X.509 certificate.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certificate {
    /** @var int How long before the end staff should know, in seconds */
    public const WARNING_TIME = 30 * DAYSECS;

    /**
     * Constructor.
     *
     * @param string $der
     * @param array $details From OpenSSL
     * @param string $issuerandserial Who issued it and its number, as signatures refer to it
     */
    private function __construct(
        /** @var string */
        public readonly string $der,
        /** @var array */
        private readonly array $details,
        /** @var string */
        public readonly string $issuerandserial,
    ) {
    }

    /**
     * Reads a certificate.
     *
     * @param string $der
     * @return self
     * @throws \UnexpectedValueException
     */
    public static function from_der(string $der): self {
        $fields = der_node::parse($der)->child(0, der::SEQUENCE)->children();
        if (($fields[0]->tag ?? 0) === 0xa0) {
            // The version may be left out.
            array_shift($fields);
        }
        $details = openssl_x509_parse(self::to_pem($der));
        if (!$details || count($fields) < 6) {
            throw new \UnexpectedValueException('Not a certificate');
        }
        return new self($der, $details, der::sequence($fields[2]->raw, $fields[0]->raw));
    }

    /**
     * Reads all certificates from a text.
     *
     * @param string $pem
     * @return self[]
     * @throws \UnexpectedValueException
     */
    public static function from_pem(string $pem): array {
        preg_match_all('/-----BEGIN CERTIFICATE-----([A-Za-z0-9+\/=\s]+)-----END CERTIFICATE-----/', $pem, $matches);
        return array_map(fn(string $text): self => self::from_der((string) base64_decode($text)), $matches[1]);
    }

    /**
     * The certificate as text.
     *
     * @return string
     */
    public function pem(): string {
        return self::to_pem($this->der);
    }

    /**
     * SHA-256 of the certificate.
     *
     * @return string
     */
    public function fingerprint(): string {
        return hash('sha256', $this->der);
    }

    /**
     * Whom it belongs to.
     *
     * @return string
     */
    public function name(): string {
        return self::readable($this->details['subject'] ?? []);
    }

    /**
     * Who issued it.
     *
     * @return string
     */
    public function issuer(): string {
        return self::readable($this->details['issuer'] ?? []);
    }

    /**
     * A part of the name of its owner.
     *
     * @param string $field Short name, such as OU
     * @return string Empty if there is none
     */
    public function subject(string $field): string {
        $value = $this->details['subject'][$field] ?? '';
        return is_array($value) ? (string) reset($value) : $value;
    }

    /**
     * Until when it is valid.
     *
     * @return int
     */
    public function valid_until(): int {
        return (int) $this->details['validTo_time_t'];
    }

    /**
     * Whether it is valid at a point in time.
     *
     * @param int $time
     * @return bool
     */
    public function is_valid_at(int $time): bool {
        return $time >= $this->details['validFrom_time_t'] && $time <= $this->valid_until();
    }

    /**
     * Whether it is made for time stamps.
     *
     * @return bool
     */
    public function is_for_time_stamps(): bool {
        return str_contains($this->details['extensions']['extendedKeyUsage'] ?? '', 'Time Stamping');
    }

    /**
     * Name of its key, as signatures can refer to it.
     *
     * @return string Empty if it has none
     */
    public function key_id(): string {
        $hex = str_replace(':', '', trim($this->details['extensions']['subjectKeyIdentifier'] ?? ''));
        return ctype_xdigit($hex) && strlen($hex) % 2 === 0 ? hex2bin($hex) : '';
    }

    /**
     * Whether the key is RSA or something else.
     *
     * @return int One of the OPENSSL_KEYTYPE constants, -1 if the key cannot be read
     */
    public function key_type(): int {
        $key = openssl_pkey_get_public($this->pem());
        return $key ? openssl_pkey_get_details($key)['type'] : -1;
    }

    /**
     * Turns a certificate into text.
     *
     * @param string $der
     * @return string
     */
    private static function to_pem(string $der): string {
        return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
    }

    /**
     * The part of a name that people know.
     *
     * @param array $name
     * @return string
     */
    private static function readable(array $name): string {
        $value = $name['CN'] ?? $name['O'] ?? $name['OU'] ?? '?';
        return fix_utf8(is_array($value) ? implode(', ', $value) : $value);
    }
}
