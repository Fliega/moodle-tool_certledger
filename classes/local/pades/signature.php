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
 * A signature found in a PDF file, and what the check of it said. The file can come from anyone.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signature {
    /** @var string The signed part is unchanged and the signature belongs to the certificate */
    public const VALID = 'valid';

    /** @var string The signed part was changed, or the signature belongs to something else */
    public const BROKEN = 'broken';

    /** @var string It uses something that cannot be checked here */
    public const UNKNOWN = 'unknown';

    /** @var int No more signatures than this are checked in one file */
    private const LIMIT = 10;

    /** @var int Bytes. Signatures with certificates and revocation lists are far smaller; the file can come from anyone */
    private const MAX_LENGTH = 256 * 1024;

    /**
     * Constructor.
     *
     * @param string $state VALID, BROKEN or UNKNOWN
     * @param bool $complete Whether the whole file is signed; if not, something was added later
     * @param certificate|null $certificate
     * @param time_stamp|null $timestamp Null if there is none or if it is not valid
     * @param bool $badtimestamp Whether there is a time stamp that is not valid
     */
    private function __construct(
        /** @var string */
        public readonly string $state,
        /** @var bool */
        public readonly bool $complete,
        /** @var certificate|null */
        public readonly ?certificate $certificate = null,
        /** @var time_stamp|null */
        public readonly ?time_stamp $timestamp = null,
        /** @var bool */
        public readonly bool $badtimestamp = false,
    ) {
    }

    /**
     * Whether the signature is valid. This says nothing about who signed.
     *
     * @return bool
     */
    public function is_valid(): bool {
        return $this->state === self::VALID;
    }

    /**
     * Checks the signatures in a file.
     *
     * @param string $pdf
     * @return self[]
     */
    public static function read_all(string $pdf): array {
        $number = '(\d{1,10})';
        $pattern = "/\/ByteRange\s*\[\s*0\s+{$number}\s+{$number}\s+{$number}\s*\]/";
        $found = [];
        for ($offset = 0; count($found) < self::LIMIT; $offset = $match[0][1] + strlen($match[0][0])) {
            if (!preg_match($pattern, $pdf, $match, PREG_OFFSET_CAPTURE, $offset)) {
                break;
            }
            $found[] = self::read($pdf, (int) $match[1][0], (int) $match[2][0], (int) $match[3][0]);
        }
        return $found;
    }

    /**
     * Checks one signature. The signed range has to be everything but the signature itself.
     *
     * @param string $pdf
     * @param int $start Where the signature starts
     * @param int $end Where it ends
     * @param int $rest Length of the signed part after it
     * @return self
     */
    private static function read(string $pdf, int $start, int $end, int $rest): self {
        $complete = $end + $rest === strlen($pdf);
        $text = $end > $start + 2 && $end + $rest <= strlen($pdf) ? substr($pdf, $start, $end - $start) : '';
        $hex = substr($text, 1, -1);
        if (!str_starts_with($text, '<') || !str_ends_with($text, '>') || !ctype_xdigit($hex) || strlen($hex) % 2) {
            return new self(self::BROKEN, $complete);
        }
        if (strlen($hex) > 2 * self::MAX_LENGTH) {
            return new self(self::UNKNOWN, $complete);
        }
        try {
            $data = new signed_data(hex2bin($hex));
            if ($data->content !== null || !$data->type->is_oid(cms::DATA)) {
                return new self(self::UNKNOWN, $complete, $data->certificate);
            }
            if (!$data->matches(substr($pdf, 0, $start) . substr($pdf, $end, $rest))) {
                return new self(self::BROKEN, $complete, $data->certificate);
            }
        } catch (\UnexpectedValueException) {
            return new self(self::UNKNOWN, $complete);
        }
        $stamp = null;
        try {
            $token = $data->time_stamp_token();
            $stamp = $token === null ? null : time_stamp::read($token, $data->signature);
        } catch (\UnexpectedValueException) {
            $token = '';
        }
        return new self(self::VALID, $complete, $data->certificate, $stamp, $token !== null && !$stamp);
    }
}
