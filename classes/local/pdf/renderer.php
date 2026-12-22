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
 * Turns a page into a PDF.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class renderer {
    /** @var string[] Classes by the value of the setting */
    public const ALL = [
        'builtin' => tcpdf_renderer::class,
        'chromium' => chromium_renderer::class,
        'weasyprint' => weasyprint_renderer::class,
    ];

    /**
     * Makes the PDF.
     *
     * @param layout $layout
     * @return string
     * @throws \moodle_exception If it fails. There is no switch to another renderer, as a document is final
     */
    abstract public function render(layout $layout): string;

    /**
     * The renderer chosen in the settings.
     *
     * @return self
     */
    public static function selected(): self {
        $class = self::ALL[get_config('tool_certledger', 'renderer') ?: 'builtin'];
        return new $class();
    }
}
