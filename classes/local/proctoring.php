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
 * Reference to a supervised session in another system. Nothing about the session itself is stored.
 *
 * It is kept with the personal details, because the other system knows whose session it was.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proctoring {
    /** @var string[] Names of the details */
    public const FIELDS = ['proctoringreference', 'proctoringhash'];

    /** @var int Characters in a reference */
    public const MAX_LENGTH = 100;

    /**
     * Checks what someone entered.
     *
     * @param string $reference Id of the session in the other system, empty for none
     * @param string $hash SHA-256 of its report, or empty
     * @return string[] Details by name
     * @throws \moodle_exception
     */
    public static function details(string $reference, string $hash): array {
        $reference = trim($reference);
        $hash = strtolower(trim($hash));
        if ($error = self::error($reference, $hash)) {
            throw new \moodle_exception($error, 'tool_certledger', '', self::MAX_LENGTH);
        }
        return array_filter(['proctoringreference' => $reference, 'proctoringhash' => $hash], fn(string $v): bool => $v !== '');
    }

    /**
     * Picks the details of the session from all personal details.
     *
     * @param string[] $details
     * @return string[]
     */
    public static function pick(array $details): array {
        return array_intersect_key($details, array_flip(self::FIELDS));
    }

    /**
     * Finds out what is wrong.
     *
     * @param string $reference
     * @param string $hash
     * @return string|null Identifier of a message, null if nothing is
     */
    private static function error(string $reference, string $hash): ?string {
        if ($hash !== '' && !preg_match('/^[0-9a-f]{64}$/', $hash)) {
            return 'error:proctoringhash';
        }
        if ($hash !== '' && $reference === '') {
            return 'error:proctoringreference';
        }
        $wrong = \core_text::strlen($reference) > self::MAX_LENGTH || $reference !== clean_param($reference, PARAM_TEXT);
        return $wrong ? 'error:proctoringreference' : null;
    }
}
