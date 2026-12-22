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

use tool_certledger\local\design;

/**
 * Makes the PDF with TCPDF, which is part of Moodle.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tcpdf_renderer extends renderer {
    /**
     * Makes the PDF.
     *
     * @param layout $layout
     * @return string
     */
    public function render(layout $layout): string {
        $margin = $layout->margin;
        $page = new page($layout->sheet(), $margin ? ['BleedBox' => $margin - design::BLEED, 'TrimBox' => $margin] : []);
        $page->SetTitle($layout->title);
        $page->SetAuthor($layout->issuer);
        $page->setViewerPreferences(['DisplayDocTitle' => true]);
        foreach ($layout->elements() as $element) {
            match ($element['type']) {
                'text' => self::text($page, $element),
                'image' => self::image($page, $element),
                'qr' => self::code($page, $element),
                'box' => self::box($page, $element),
            };
        }
        return $page->Output('', 'S');
    }

    /**
     * Writes a text.
     *
     * @param page $page
     * @param array $element
     */
    private static function text(page $page, array $element): void {
        $page->use_font($element);
        $page->SetTextColorArray(self::rgb($element['color']));
        $page->MultiCell(
            $element['width'] / 10,
            0,
            $element['text'],
            0,
            ['left' => 'L', 'center' => 'C', 'right' => 'R'][$element['align']],
            false,
            1,
            $element['x'] / 10,
            $element['y'] / 10
        );
    }

    /**
     * Draws an image, centred in its area unless it is stretched.
     *
     * @param page $page
     * @param array $element
     */
    private static function image(page $page, array $element): void {
        $page->Image(
            '@' . $element['content'],
            $element['x'] / 10,
            $element['y'] / 10,
            $element['width'] / 10,
            $element['height'] / 10,
            fitbox: $element['stretch'] ? false : 'CM'
        );
    }

    /**
     * Draws a QR code, on white and with the free space that scanners need.
     *
     * @param page $page
     * @param array $element
     */
    private static function code(page $page, array $element): void {
        $size = $element['width'] / 10;
        $style = ['padding' => 'auto', 'fgcolor' => [0, 0, 0], 'bgcolor' => [255, 255, 255]];
        $page->write2DBarcode($element['url'], 'QRCODE,M', $element['x'] / 10, $element['y'] / 10, $size, $size, $style);
    }

    /**
     * Draws a box. The line is inside of its area.
     *
     * @param page $page
     * @param array $element
     */
    private static function box(page $page, array $element): void {
        $line = $element['line'] / 10;
        $page->Rect(
            $element['x'] / 10 + $line / 2,
            $element['y'] / 10 + $line / 2,
            max(0, $element['width'] / 10 - $line),
            max(0, $element['height'] / 10 - $line),
            ($element['fill'] === '' ? '' : 'F') . ($line ? 'D' : ''),
            ['all' => ['width' => $line, 'color' => self::rgb($element['color']), 'join' => 'miter']],
            $element['fill'] === '' ? [] : self::rgb($element['fill'])
        );
    }

    /**
     * Red, green and blue of a colour.
     *
     * @param string $color
     * @return int[]
     */
    private static function rgb(string $color): array {
        return array_map('hexdec', str_split(substr($color, 1), 2));
    }
}
