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
 * Writes ASN.1 structures in DER, the binary form of certificates and signatures.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class der {
    /** @var int */
    public const INTEGER = 0x02;

    /** @var int */
    public const OCTETS = 0x04;

    /** @var int */
    public const OID = 0x06;

    /** @var int */
    public const TIME = 0x18;

    /** @var int */
    public const SEQUENCE = 0x30;

    /** @var int */
    public const SET = 0x31;

    /**
     * An element of any type.
     *
     * @param int $tag
     * @param string $content
     * @return string
     */
    public static function element(int $tag, string $content): string {
        $length = strlen($content);
        if ($length < 0x80) {
            return chr($tag) . chr($length) . $content;
        }
        $bytes = ltrim(pack('N', $length), "\0");
        return chr($tag) . chr(0x80 | strlen($bytes)) . $bytes . $content;
    }

    /**
     * A sequence.
     *
     * @param string ...$parts
     * @return string
     */
    public static function sequence(string ...$parts): string {
        return self::element(self::SEQUENCE, implode('', $parts));
    }

    /**
     * A set, in the order that DER demands.
     *
     * @param string ...$parts
     * @return string
     */
    public static function set(string ...$parts): string {
        sort($parts, SORT_STRING);
        return self::element(self::SET, implode('', $parts));
    }

    /**
     * An element with a number in place of its type.
     *
     * @param int $number
     * @param string $content
     * @return string
     */
    public static function tagged(int $number, string $content): string {
        return self::element(0xa0 | $number, $content);
    }

    /**
     * A positive integer.
     *
     * @param string $bytes Big-endian
     * @return string
     */
    public static function integer(string $bytes): string {
        $bytes = ltrim($bytes, "\0");
        return self::element(self::INTEGER, $bytes === '' || ord($bytes[0]) & 0x80 ? "\0" . $bytes : $bytes);
    }

    /**
     * Bytes.
     *
     * @param string $bytes
     * @return string
     */
    public static function octets(string $bytes): string {
        return self::element(self::OCTETS, $bytes);
    }

    /**
     * An object identifier.
     *
     * @param string $oid For example 1.2.840.113549.1.7.2
     * @return string
     */
    public static function oid(string $oid): string {
        $numbers = array_map('intval', explode('.', $oid));
        $first = array_shift($numbers) * 40 + array_shift($numbers);
        $content = '';
        foreach ([$first, ...$numbers] as $number) {
            $bytes = chr($number & 0x7f);
            while ($number >>= 7) {
                $bytes = chr($number & 0x7f | 0x80) . $bytes;
            }
            $content .= $bytes;
        }
        return self::element(self::OID, $content);
    }

    /**
     * An algorithm.
     *
     * @param string $oid
     * @param bool $null Whether it has empty parameters instead of none
     * @return string
     */
    public static function algorithm(string $oid, bool $null = false): string {
        return self::sequence(self::oid($oid), $null ? "\x05\0" : '');
    }
}
