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

namespace tool_certledger\local\oid4vci;

use tool_certledger\local\signing\encoder;

/**
 * A value that a wallet has to sign, so that an old proof cannot be used again.
 *
 * Anyone may ask for one, so nothing is stored: it is the current time, encrypted by the site.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nonce {
    /** @var int Seconds for which it can be used */
    public const LIFETIME = 300;

    /** @var string Keeps other values that the site has encrypted from being taken for one */
    private const PURPOSE = 'oid4vci-nonce:';

    /**
     * Makes one.
     *
     * @return string
     */
    public static function create(): string {
        $time = \core\di::get(\core\clock::class)->time();
        return encoder::base64url(\core\encryption::encrypt(self::PURPOSE . $time));
    }

    /**
     * Whether this site has made it in the last minutes.
     *
     * @param string $nonce
     * @return bool
     */
    public static function is_valid(string $nonce): bool {
        try {
            $value = \core\encryption::decrypt((string) base64_decode(strtr($nonce, '-_', '+/')));
        } catch (\moodle_exception) {
            return false;
        }
        if (!str_starts_with($value, self::PURPOSE)) {
            return false;
        }
        $age = \core\di::get(\core\clock::class)->time() - (int) substr($value, strlen(self::PURPOSE));
        return $age >= 0 && $age <= self::LIFETIME;
    }
}
