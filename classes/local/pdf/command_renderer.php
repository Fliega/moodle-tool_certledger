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

use tool_certledger\local\program;

/**
 * Makes the PDF with a program on the server.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class command_renderer extends renderer {
    /** @var int Seconds after which the program is stopped */
    protected const TIMEOUT = 60;

    /**
     * Path of the program, from the settings.
     *
     * @return string
     */
    abstract protected function path(): string;

    /**
     * Arguments for the program.
     *
     * @param string $directory For temporary files
     * @param string $source HTML file
     * @param string $target PDF file to be written
     * @return string[]
     */
    abstract protected function arguments(string $directory, string $source, string $target): array;

    /**
     * Makes the PDF.
     *
     * @param layout $layout
     * @return string
     */
    public function render(layout $layout): string {
        $path = $this->path();
        if (!is_file($path) || !is_executable($path)) {
            throw new \moodle_exception('error:renderer', 'tool_certledger', '', null, "Not executable: {$path}");
        }
        $directory = make_request_directory();
        $source = "{$directory}/page.html";
        $target = "{$directory}/page.pdf";
        file_put_contents($source, html_page::build($layout));
        try {
            $command = [$path, ...$this->arguments($directory, $source, $target)];
            $output = program::run($command, $directory, static::TIMEOUT);
        } catch (\RuntimeException $e) {
            throw new \moodle_exception('error:renderer', 'tool_certledger', '', null, $e->getMessage());
        }
        $pdf = is_file($target) ? (string) file_get_contents($target) : '';
        if (!str_starts_with($pdf, '%PDF-')) {
            $output = substr($output, 0, 2000);
            throw new \moodle_exception('error:renderer', 'tool_certledger', '', null, "No PDF: {$output}");
        }
        return $pdf;
    }
}
