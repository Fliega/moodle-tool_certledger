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

namespace tool_certledger\local\pades;

/**
 * Finds the parts of a PDF file to which a signature is added.
 *
 * This is for files that a renderer of this plugin has just made: saved once, and with a table of objects in plain text.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_structure {
    /** @var int Position of the table of objects */
    public readonly int $table;

    /** @var string */
    public readonly string $trailer;

    /** @var int[] Positions by number of the object */
    private array $offsets = [];

    /**
     * Reads the table of objects.
     *
     * @param string $pdf
     * @throws signature_exception
     */
    public function __construct(
        /** @var string */
        private readonly string $pdf,
    ) {
        if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/D', substr($pdf, -64), $match)) {
            throw new signature_exception(get_string('problem:pdfincomplete', 'tool_certledger'));
        }
        $this->table = (int) $match[1];
        $table = substr($pdf, $this->table);
        $end = strpos($table, 'trailer');
        if (!str_starts_with($table, 'xref') || $end === false) {
            throw new signature_exception(get_string('problem:pdftable', 'tool_certledger'));
        }
        $this->trailer = substr($table, $end);
        if (preg_match('/\/(Prev|Encrypt)\b/', $this->trailer)) {
            throw new signature_exception(get_string('problem:pdfencrypted', 'tool_certledger'));
        }
        $number = 0;
        preg_match_all('/^(\d+) (\d+)(?: ([nf]))?\s*$/m', substr($table, 0, $end), $lines, PREG_SET_ORDER);
        foreach ($lines as $line) {
            if (!isset($line[3])) {
                $number = (int) $line[1];
                continue;
            }
            if ($line[3] === 'n') {
                $this->offsets[$number] = (int) $line[1];
            }
            $number++;
        }
    }

    /**
     * Number that a new object can have.
     *
     * @return int
     */
    public function next_number(): int {
        return self::number($this->trailer, '/Size\s+(\d+)');
    }

    /**
     * Number of the root of the document.
     *
     * @return int
     */
    public function root(): int {
        return self::number($this->trailer, '/Root\s+(\d+)\s+0\s+R');
    }

    /**
     * Number of the first page.
     *
     * @return int
     * @throws signature_exception
     */
    public function first_page(): int {
        $number = self::number($this->dictionary($this->root()), '/Pages\s+(\d+)\s+0\s+R');
        for ($depth = 0; $depth < 20; $depth++) {
            $node = $this->dictionary($number);
            if (!str_contains($node, '/Kids')) {
                return $number;
            }
            $number = self::number($node, '/Kids\s*\[\s*(\d+)\s+0\s+R');
        }
        throw new signature_exception(get_string('problem:pdfnopage', 'tool_certledger'));
    }

    /**
     * An object that is a dictionary.
     *
     * @param int $number
     * @return string
     * @throws signature_exception
     */
    public function dictionary(int $number): string {
        $offset = $this->offsets[$number] ?? strlen($this->pdf);
        $end = strpos($this->pdf, 'endobj', $offset);
        $object = $end === false ? '' : substr($this->pdf, $offset, $end - $offset);
        if (!preg_match("/^\s*{$number}\s+0\s+obj\s*(<<.*>>)\s*$/sD", $object, $match)) {
            throw new signature_exception(get_string('problem:pdfobject', 'tool_certledger', $number));
        }
        return $match[1];
    }

    /**
     * Adds entries to a dictionary.
     *
     * @param string $dictionary
     * @param string $entries
     * @return string
     */
    public static function extend(string $dictionary, string $entries): string {
        return substr($dictionary, 0, -2) . " {$entries} >>";
    }

    /**
     * Finds a number.
     *
     * @param string $text
     * @param string $pattern
     * @return int
     * @throws signature_exception
     */
    private static function number(string $text, string $pattern): int {
        if (!preg_match('~' . $pattern . '~', $text, $match)) {
            throw new signature_exception(get_string('problem:pdfmissing', 'tool_certledger', $pattern));
        }
        return (int) $match[1];
    }
}
