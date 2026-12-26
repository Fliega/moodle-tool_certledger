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

namespace tool_certledger\local\wallet;

use tool_certledger\local\pades\certificate;

/**
 * The certificate from Apple that signs passes.
 *
 * It names the kind of pass and the team, so nobody has to enter them.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apple_certificate {
    /**
     * Constructor.
     *
     * @param certificate $certificate
     * @param string $key Private key
     * @param string[] $chain Certificates of the authorities above
     * @param string $passtype
     * @param string $team
     */
    private function __construct(
        /** @var certificate */
        public readonly certificate $certificate,
        /** @var string */
        private readonly string $key,
        /** @var string[] */
        private readonly array $chain,
        /** @var string */
        public readonly string $passtype,
        /** @var string */
        public readonly string $team,
    ) {
    }

    /**
     * Whether a certificate is set up.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return settings_file::is_set('applep12file');
    }

    /**
     * Reads the files from the settings.
     *
     * @return self
     * @throws wallet_exception
     */
    public static function from_settings(): self {
        $password = (string) get_config('tool_certledger', 'applep12password');
        $password = $password === '' ? '' : \core\encryption::decrypt($password);
        if (!openssl_pkcs12_read(settings_file::read('applep12file'), $parts, $password) || empty($parts['pkey'])) {
            // Files exported by a Mac often use ciphers that OpenSSL 3 has turned off; its message says so.
            throw new wallet_exception(get_string('problem:p12', 'tool_certledger', openssl_error_string()));
        }
        try {
            $certificate = certificate::from_pem($parts['cert'])[0];
            $chain = array_map(fn(certificate $one): string => $one->pem(), [
                ...certificate::from_pem(implode("\n", $parts['extracerts'] ?? [])),
                ...self::authority(),
            ]);
        } catch (\UnexpectedValueException $e) {
            throw new wallet_exception($e->getMessage());
        }
        $passtype = $certificate->subject('UID');
        $team = $certificate->subject('OU');
        if (!str_starts_with($passtype, 'pass.') || $team === '') {
            throw new wallet_exception(get_string('problem:passtype', 'tool_certledger'));
        }
        if (!$chain) {
            throw new wallet_exception(get_string('problem:wwdr', 'tool_certledger'));
        }
        return new self($certificate, $parts['pkey'], $chain, $passtype, $team);
    }

    /**
     * Signs data as Apple wants it: detached, with the time and the intermediate certificate.
     *
     * @param string $data
     * @return string
     * @throws wallet_exception
     */
    public function sign(string $data): string {
        if (!$this->certificate->is_valid_at(\core\di::get(\core\clock::class)->time())) {
            throw new wallet_exception(get_string('problem:certificatedate', 'tool_certledger'));
        }
        $directory = make_request_directory();
        file_put_contents("{$directory}/data", $data);
        file_put_contents("{$directory}/chain", implode("\n", $this->chain));
        $done = openssl_cms_sign(
            "{$directory}/data",
            "{$directory}/signature",
            $this->certificate->pem(),
            $this->key,
            null,
            OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY,
            OPENSSL_ENCODING_DER,
            "{$directory}/chain"
        );
        if (!$done) {
            throw new wallet_exception((string) openssl_error_string());
        }
        return (string) file_get_contents("{$directory}/signature");
    }

    /**
     * The intermediate certificate of Apple, which is offered for download as DER.
     *
     * @return certificate[]
     */
    private static function authority(): array {
        if (!settings_file::is_set('applewwdrfile')) {
            return [];
        }
        $content = settings_file::read('applewwdrfile');
        return str_contains($content, '-----BEGIN') ? certificate::from_pem($content) : [certificate::from_der($content)];
    }
}
