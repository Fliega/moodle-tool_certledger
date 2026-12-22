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

namespace tool_certledger\local\pdf;

/**
 * Makes the PDF with Chromium or Google Chrome.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chromium_renderer extends command_renderer {
    /**
     * Path of the program, from the settings.
     *
     * @return string
     */
    protected function path(): string {
        return (string) get_config('tool_certledger', 'chromiumpath');
    }

    /**
     * Arguments for the program. The sandbox stays on, and no address can be resolved.
     *
     * @param string $directory
     * @param string $source
     * @param string $target
     * @return string[]
     */
    protected function arguments(string $directory, string $source, string $target): array {
        return [
            '--headless',
            '--disable-gpu',
            '--disable-extensions',
            '--disable-background-networking',
            '--no-first-run',
            '--host-resolver-rules=MAP * ~NOTFOUND',
            "--user-data-dir={$directory}/profile",
            '--no-pdf-header-footer',
            "--print-to-pdf={$target}",
            "file://{$source}",
        ];
    }
}
