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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/pdflib.php');

/**
 * A single page in TCPDF without margins, header and footer.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page extends \pdf {
    /**
     * Constructor.
     *
     * @param int[] $size Width and height in tenths of a millimetre
     * @param int[] $edges Distance of other page boxes from the edge of the sheet, by name
     */
    public function __construct(array $size = [2100, 2970], array $edges = []) {
        [$width, $height] = $size;
        $format = array_map(fn(int $edge): array => [
            'llx' => $edge / 10,
            'lly' => $edge / 10,
            'urx' => ($width - $edge) / 10,
            'ury' => ($height - $edge) / 10,
        ], ['MediaBox' => 0] + $edges);
        $orientation = $width > $height ? 'L' : 'P';
        parent::__construct($orientation, 'mm', $format);
        $this->tcpdflink = false;
        $this->setPrintHeader(false);
        $this->setPrintFooter(false);
        $this->SetMargins(0, 0, 0);
        $this->SetAutoPageBreak(false);
        $this->setCellPaddings(0, 0, 0, 0);
        $this->setCellMargins(0, 0, 0, 0);
        $this->AddPage($orientation, $format);
    }

    /**
     * Height a text needs, in millimetres.
     *
     * @param array $element
     * @return float
     */
    public function text_height(array $element): float {
        $this->use_font($element);
        return (float) $this->getStringHeight($element['width'] / 10, $element['text']);
    }

    /**
     * Selects the font of an element.
     *
     * @param array $element
     */
    public function use_font(array $element): void {
        $style = ($element['bold'] ? 'B' : '') . ($element['italic'] ? 'I' : '');
        $this->SetFont(layout::FONTS[$element['font']], $style, $element['size']);
    }
}
