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

use tool_certledger\local\program;

/**
 * Signs with a program on the server, which can use a key that never leaves its hardware (HSM) or a cloud service.
 *
 * The program gets the data on its input and writes the signature (SHA-256 with RSA PKCS #1 v1.5, or ECDSA in DER) to its output.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class command_signer extends signer {
    /** @var int Seconds after which the program is stopped */
    private const TIMEOUT = 30;

    /**
     * Takes the certificates from the settings.
     *
     * @return self
     * @throws signature_exception
     */
    protected static function from_settings(): self {
        $certificates = certificate::from_pem(self::read_file('signcertificates'));
        if (!$certificates) {
            throw new signature_exception(get_string('problem:nocertificate', 'tool_certledger'));
        }
        return new self(array_shift($certificates), $certificates);
    }

    /**
     * Signs data with SHA-256.
     *
     * @param string $data
     * @return string
     * @throws signature_exception
     */
    protected function make_signature(string $data): string {
        $path = (string) get_config('tool_certledger', 'signcommand');
        if (!is_file($path) || !is_executable($path)) {
            throw new signature_exception(get_string('problem:notexecutable', 'tool_certledger', $path));
        }
        try {
            return program::run([$path], make_request_directory(), self::TIMEOUT, $data);
        } catch (\RuntimeException $e) {
            throw new signature_exception($e->getMessage());
        }
    }
}
