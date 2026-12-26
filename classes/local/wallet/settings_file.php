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

/**
 * Files with keys and certificates that are named in the settings.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_file {
    /**
     * Whether a file is named.
     *
     * @param string $setting
     * @return bool
     */
    public static function is_set(string $setting): bool {
        return (string) get_config('tool_certledger', $setting) !== '';
    }

    /**
     * Reads a file.
     *
     * @param string $setting
     * @return string
     * @throws wallet_exception
     */
    public static function read(string $setting): string {
        $path = (string) get_config('tool_certledger', $setting);
        if (!is_file($path) || !is_readable($path)) {
            throw new wallet_exception(get_string('problem:notreadable', 'tool_certledger', $path));
        }
        return (string) file_get_contents($path);
    }
}
