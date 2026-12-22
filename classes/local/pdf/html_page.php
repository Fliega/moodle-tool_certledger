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
 * The page as an HTML file for programs that turn HTML into PDF. It contains everything and loads nothing.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class html_page {
    /** @var string[] Fonts, starting with those that the size of the text was calculated for */
    private const FONTS = [
        'sans' => 'FreeSans, Helvetica, Arial, sans-serif',
        'serif' => 'FreeSerif, "Times New Roman", Times, serif',
        'mono' => 'FreeMono, "Courier New", Courier, monospace',
    ];

    /**
     * Builds the file.
     *
     * @param layout $layout
     * @return string
     */
    public static function build(layout $layout): string {
        [$width, $height] = array_map(self::length(...), $layout->sheet());
        $elements = implode("\n", array_map(self::element(...), $layout->elements()));
        $language = s(get_html_lang_attribute_value(current_language()));
        $title = s($layout->title);
        $issuer = s($layout->issuer);
        return <<<HTML
            <!DOCTYPE html>
            <html lang="{$language}">
            <head>
            <meta charset="utf-8">
            <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'">
            <meta name="author" content="{$issuer}">
            <title>{$title}</title>
            <style>
            @page { size: {$width} {$height}; margin: 0; }
            html, body { margin: 0; }
            main { position: relative; width: {$width}; height: {$height}; overflow: hidden; }
            main > * { position: absolute; margin: 0; box-sizing: border-box; print-color-adjust: exact;
                -webkit-print-color-adjust: exact; }
            p { line-height: 1.25; white-space: pre-wrap; overflow-wrap: anywhere; unicode-bidi: plaintext; }
            </style>
            </head>
            <body><main>
            {$elements}
            </main></body>
            </html>
            HTML;
    }

    /**
     * One element.
     *
     * @param array $element
     * @return string
     */
    private static function element(array $element): string {
        $style = [
            'left' => self::length($element['x']),
            'top' => self::length($element['y']),
            'width' => self::length($element['width']),
            'height' => self::length($element['height']),
        ];
        return match ($element['type']) {
            'text' => \html_writer::tag('p', s($element['text']), ['style' => self::css($style + [
                'font-family' => self::FONTS[$element['font']],
                'font-size' => $element['size'] . 'pt',
                'font-weight' => $element['bold'] ? 'bold' : 'normal',
                'font-style' => $element['italic'] ? 'italic' : 'normal',
                'text-align' => $element['align'],
                'color' => $element['color'],
            ])]),
            'image' => self::image(
                $element['content'],
                getimagesizefromstring($element['content'])['mime'],
                $style + ['object-fit' => $element['stretch'] ? 'fill' : 'contain']
            ),
            'qr' => self::image(self::code($element['url']), 'image/svg+xml', $style),
            'box' => \html_writer::div('', '', ['style' => self::css($style + [
                'background' => $element['fill'] ?: 'none',
                'border' => self::length($element['line']) . ' solid ' . $element['color'],
            ])]),
        };
    }

    /**
     * An image within the file.
     *
     * @param string $content
     * @param string $type
     * @param string[] $style
     * @return string
     */
    private static function image(string $content, string $type, array $style): string {
        return \html_writer::empty_tag('img', [
            'src' => "data:{$type};base64," . base64_encode($content),
            'alt' => '',
            'style' => self::css($style),
        ]);
    }

    /**
     * A QR code with the free space that scanners need.
     *
     * @param string $url
     * @return string SVG
     */
    private static function code(string $url): string {
        global $CFG;
        require_once($CFG->libdir . '/tcpdf/tcpdf_barcodes_2d.php');
        $code = (new \TCPDF2DBarcode($url, 'QRCODE,M'))->getBarcodeArray();
        $path = '';
        foreach ($code['bcode'] as $y => $row) {
            foreach (array_keys(array_filter($row)) as $x) {
                $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
            }
        }
        $size = $code['num_cols'] + 8;
        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$size} {$size}\" shape-rendering=\"crispEdges\">"
            . "<path fill=\"#fff\" d=\"M0 0h{$size}v{$size}H0z\"/><path d=\"{$path}\"/></svg>";
    }

    /**
     * Tenths of a millimetre as a length in CSS.
     *
     * @param int $length
     * @return string
     */
    private static function length(int $length): string {
        return sprintf('%.1Fmm', $length / 10);
    }

    /**
     * Properties as text.
     *
     * @param string[] $style
     * @return string
     */
    private static function css(array $style): string {
        return implode(';', array_map(fn(string $key, string $value): string => "{$key}:{$value}", array_keys($style), $style));
    }
}
