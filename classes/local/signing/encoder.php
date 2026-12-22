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
 * Text forms of binary data that standards for credentials ask for.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class encoder {
    /** @var string Alphabet of base58btc */
    private const BASE58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    /** @var string Namespace for addresses, from RFC 9562 */
    private const UUID_NAMESPACE_URL = '6ba7b8119dad11d180b400c04fd430c8';

    /**
     * Base64 for URLs, without padding.
     *
     * @param string $data
     * @return string
     */
    public static function base64url(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base58 as in Bitcoin, with the prefix z of multibase.
     *
     * @param string $data
     * @return string
     */
    public static function multibase58(string $data): string {
        $digits = [];
        foreach (unpack('C*', $data) as $carry) {
            foreach ($digits as $i => $digit) {
                $carry += $digit << 8;
                $digits[$i] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
            while ($carry > 0) {
                $digits[] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
        }
        $zeros = strspn($data, "\0");
        $text = implode('', array_map(fn(int $digit): string => self::BASE58[$digit], array_reverse($digits)));
        return 'z' . str_repeat('1', $zeros) . $text;
    }

    /**
     * A UUID (version 5) that is always the same for the same name.
     *
     * @param string $name
     * @return string With the prefix urn:uuid:
     */
    public static function uuid_urn(string $name): string {
        $bytes = substr(sha1(hex2bin(self::UUID_NAMESPACE_URL) . $name, true), 0, 16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x50);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
        return 'urn:uuid:' . vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * A point in time as in XML Schema, in UTC.
     *
     * @param int $time
     * @return string
     */
    public static function datetime(int $time): string {
        return gmdate('Y-m-d\TH:i:s\Z', $time);
    }
}
