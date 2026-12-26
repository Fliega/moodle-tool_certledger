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
 * Signs with a key from a .p12 file.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class p12_signer extends signer {
    /** @var string Private key */
    private string $key;

    /**
     * Takes the content of a file.
     *
     * @param string $content
     * @param string $password
     * @return self
     * @throws signature_exception
     */
    public static function from_content(string $content, string $password): self {
        if (!openssl_pkcs12_read($content, $parts, $password) || empty($parts['pkey'])) {
            // Old files use ciphers that OpenSSL 3 has turned off; its message says so.
            throw new signature_exception(get_string('problem:p12', 'tool_certledger', openssl_error_string()));
        }
        $chain = certificate::from_pem(implode("\n", $parts['extracerts'] ?? []));
        $signer = new self(certificate::from_pem($parts['cert'])[0], $chain);
        $signer->key = $parts['pkey'];
        return $signer;
    }

    /**
     * Takes key and certificate from the settings.
     *
     * @return self
     */
    protected static function from_settings(): self {
        $password = (string) get_config('tool_certledger', 'p12password');
        return self::from_content(self::read_file('p12file'), $password === '' ? '' : \core\encryption::decrypt($password));
    }

    /**
     * Signs data with SHA-256.
     *
     * @param string $data
     * @return string
     * @throws signature_exception
     */
    protected function make_signature(string $data): string {
        if (!openssl_sign($data, $signature, $this->key, OPENSSL_ALGO_SHA256)) {
            throw new signature_exception((string) openssl_error_string());
        }
        return $signature;
    }
}
