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

namespace tool_certledger\local;

/**
 * JSON with one single form for the same data, so that it can be hashed.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class canonical_json {
    /**
     * Encodes data with sorted keys and without spaces, as in RFC 8785.
     *
     * Floats are refused, because their text form is not the same everywhere. Keys have to be ASCII.
     *
     * @param array $data
     * @param bool $decimals Allow numbers with up to two decimals, whose text form is the same everywhere
     * @return string
     * @throws \JsonException
     */
    public static function encode(array $data, bool $decimals = false): string {
        return json_encode(
            self::normalise($data, $decimals),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS
        );
    }

    /**
     * Sorts the keys on all levels.
     *
     * @param array $data
     * @param bool $decimals
     * @return array
     */
    private static function normalise(array $data, bool $decimals): array {
        if (!array_is_list($data)) {
            ksort($data, SORT_STRING);
        }
        foreach ($data as $key => $value) {
            if (is_float($value) && !($decimals && abs($value) < 1e9 && round($value, 2) === $value)) {
                throw new \coding_exception('Floats cannot be hashed, use a string: ' . $key);
            }
            if (is_array($value)) {
                $data[$key] = self::normalise($value, $decimals);
            }
        }
        return $data;
    }
}
