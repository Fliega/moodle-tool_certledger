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
 * Has the key and certificate that sign PDF files.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class signer {
    /** @var string[] Classes by value of the setting */
    private const KINDS = ['p12' => p12_signer::class, 'command' => command_signer::class];

    /**
     * Constructor.
     *
     * @param certificate $certificate
     * @param certificate[] $chain Certificates of the authorities above
     */
    protected function __construct(
        /** @var certificate */
        public readonly certificate $certificate,
        /** @var certificate[] */
        public readonly array $chain,
    ) {
    }

    /**
     * The signer chosen in the settings.
     *
     * @return self|null Null if PDF files are not signed
     * @throws signature_exception If it does not work
     */
    public static function selected(): ?self {
        $class = self::KINDS[get_config('tool_certledger', 'pdfsigner')] ?? null;
        if (!$class) {
            return null;
        }
        try {
            return $class::from_settings();
        } catch (\UnexpectedValueException $e) {
            throw new signature_exception($e->getMessage());
        }
    }

    /**
     * Takes key and certificate from the settings.
     *
     * @return self
     * @throws signature_exception
     */
    abstract protected static function from_settings(): self;

    /**
     * Signs data with SHA-256.
     *
     * @param string $data
     * @return string
     * @throws signature_exception
     */
    abstract protected function make_signature(string $data): string;

    /**
     * Signs data. The result is checked, so a wrong key or a program that fails quietly is noticed at once.
     *
     * @param string $data
     * @return string
     * @throws signature_exception
     */
    public function sign(string $data): string {
        if (!$this->certificate->is_valid_at(\core\di::get(\core\clock::class)->time())) {
            throw new signature_exception(get_string('problem:certificatedate', 'tool_certledger'));
        }
        $signature = $this->make_signature($data);
        if (openssl_verify($data, $signature, $this->certificate->pem(), OPENSSL_ALGO_SHA256) !== 1) {
            throw new signature_exception(get_string('problem:signaturemismatch', 'tool_certledger'));
        }
        return $signature;
    }

    /**
     * Reads a file named in the settings.
     *
     * @param string $setting
     * @return string
     * @throws signature_exception
     */
    protected static function read_file(string $setting): string {
        $path = (string) get_config('tool_certledger', $setting);
        if (!is_file($path) || !is_readable($path)) {
            throw new signature_exception(get_string('problem:notreadable', 'tool_certledger', $path));
        }
        return (string) file_get_contents($path);
    }
}
