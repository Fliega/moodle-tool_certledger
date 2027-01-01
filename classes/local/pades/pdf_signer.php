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
 * Signs PDF files as in PAdES (ETSI EN 319 142-1), level B-B, or B-T with a time stamp.
 *
 * The signature is added to the end, so it does not matter which renderer made the file. It certifies the document: programs
 * that follow the standard warn about any later change.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_signer {
    /** @var int Space for the numbers of the signed range */
    private const RANGE_LENGTH = 48;

    /** @var int Bytes for the signature without certificates */
    private const SIGNATURE_LENGTH = 2048;

    /** @var int Bytes for a time stamp, which contains the certificates of the authority */
    private const TIME_STAMP_LENGTH = 16384;

    /**
     * Signs a file as the settings say.
     *
     * @param string $pdf
     * @return signed_pdf With the same content if PDF files are not signed
     * @throws signature_exception
     */
    public static function apply(string $pdf): signed_pdf {
        $signer = signer::selected();
        return $signer ? self::sign($pdf, $signer, time_stamp::is_enabled()) : new signed_pdf($pdf);
    }

    /**
     * Tries out key, certificate and time stamp without a file.
     *
     * @throws signature_exception
     */
    public static function test(): void {
        $signer = signer::selected();
        if (!$signer) {
            throw new signature_exception(get_string('problem:pdfnotsigned', 'tool_certledger'));
        }
        cms::make($signer, hash('sha256', '', true), time_stamp::is_enabled() ? self::stamper() : null);
    }

    /**
     * What gets the time stamp. Written as "time_stamp::request(...)" inside of the call, a refused time stamp breaks
     * later calls of hash() on PHP 8.1 when the string buffer of OPcache is full.
     *
     * @return callable
     */
    private static function stamper(): callable {
        return fn(string $signature): string => time_stamp::request($signature);
    }

    /**
     * Signs a file.
     *
     * @param string $pdf
     * @param signer $signer
     * @param bool $stamp Whether to get a time stamp
     * @return signed_pdf
     * @throws signature_exception
     */
    public static function sign(string $pdf, signer $signer, bool $stamp): signed_pdf {
        $length = self::SIGNATURE_LENGTH + ($stamp ? self::TIME_STAMP_LENGTH : 0);
        foreach ([$signer->certificate, ...$signer->chain] as $certificate) {
            $length += strlen($certificate->der);
        }
        // The signature covers the positions of its own gap. Both are therefore filled up to their final length first and
        // replaced later by text of the same length, so that no position moves.
        $range = '/ByteRange [' . str_repeat(' ', self::RANGE_LENGTH) . ']';
        $space = '<' . str_repeat('0', 2 * $length) . '>';
        $update = self::update($pdf, "{$range} /Contents {$space}");

        $start = strpos($update, $space);
        $end = $start + strlen($space);
        $numbers = '0 ' . (strlen($pdf) + $start) . ' ' . (strlen($pdf) + $end) . ' ' . (strlen($update) - $end);
        $update = str_replace($range, '/ByteRange [' . str_pad($numbers, self::RANGE_LENGTH) . ']', $update);

        $digest = hash('sha256', $pdf . substr($update, 0, $start) . substr($update, $end), true);
        $signature = bin2hex(cms::make($signer, $digest, $stamp ? self::stamper() : null));
        if (strlen($signature) > 2 * $length) {
            throw new signature_exception(get_string('problem:signaturelong', 'tool_certledger'));
        }
        $content = $pdf . substr_replace($update, $signature, $start + 1, strlen($signature));

        // A file is made only once, so it must not leave with a signature that others would reject.
        $check = signature::read_all($content)[0] ?? null;
        if (!$check?->is_valid() || !$check->complete || ($stamp && !$check->timestamp)) {
            throw new signature_exception(get_string('problem:signatureunconfirmed', 'tool_certledger'));
        }
        return new signed_pdf($content, $signer->certificate, $check->timestamp);
    }

    /**
     * The part that is added to the file: the signature, its field, and new versions of the root and the first page.
     *
     * @param string $pdf
     * @param string $entries Signed range and signature
     * @return string
     * @throws signature_exception
     */
    private static function update(string $pdf, string $entries): string {
        $structure = new pdf_structure($pdf);
        [$root, $page, $signature] = [$structure->root(), $structure->first_page(), $structure->next_number()];
        [$field, $form] = [$signature + 1, $signature + 2];
        $time = gmdate('\D\:YmdHis\Z', \core\di::get(\core\clock::class)->time());

        $catalog = $structure->dictionary($root);
        if (preg_match('/\/(AcroForm|Perms)\b/', $catalog)) {
            throw new signature_exception(get_string('problem:pdfform', 'tool_certledger'));
        }
        $version = str_contains($catalog, '/Version') ? '' : '/Version /1.7 ';
        // Nothing may be changed after this signature (P 1).
        $rule = '<< /Type /SigRef /TransformMethod /DocMDP /TransformParams << /Type /TransformParams /P 1 /V /1.2 >> >>';
        $objects = [
            $root => pdf_structure::extend(
                $catalog,
                "{$version}/AcroForm {$form} 0 R /Perms << /DocMDP {$signature} 0 R >>"
            ),
            $page => self::annotate($structure->dictionary($page), "{$field} 0 R"),
            $signature => "<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached {$entries}"
                . " /M ({$time}) /Reference [{$rule}] >>",
            $field => "<< /Type /Annot /Subtype /Widget /FT /Sig /T (Signature) /V {$signature} 0 R /P {$page} 0 R"
                . ' /Rect [0 0 0 0] /F 132 >>',
            $form => "<< /Fields [{$field} 0 R] /SigFlags 3 >>",
        ];
        ksort($objects);
        return self::write($objects, $pdf, $structure);
    }

    /**
     * Writes objects and the table that leads to them.
     *
     * @param string[] $objects By number
     * @param string $pdf
     * @param pdf_structure $structure
     * @return string
     */
    private static function write(array $objects, string $pdf, pdf_structure $structure): string {
        $update = "\n";
        $table = "xref\n";
        foreach ($objects as $number => $object) {
            $table .= sprintf("%d 1\n%010d 00000 n \n", $number, strlen($pdf) + strlen($update));
            $update .= "{$number} 0 obj\n{$object}\nendobj\n";
        }
        $new = strtoupper(md5($pdf . $update));
        $first = preg_match('/\/ID\s*\[\s*<([0-9A-Fa-f]+)>/', $structure->trailer, $match) ? $match[1] : strtoupper(md5($pdf));
        $info = preg_match('/\/Info\s+\d+\s+0\s+R/', $structure->trailer, $match) ? "{$match[0]} " : '';
        $size = max(array_keys($objects)) + 1;
        return $update . $table . "trailer\n<< /Size {$size} /Root {$structure->root()} 0 R {$info}/ID [<{$first}> <{$new}>]"
            . " /Prev {$structure->table} >>\nstartxref\n" . (strlen($pdf) + strlen($update)) . "\n%%EOF\n";
    }

    /**
     * Adds the field to the page.
     *
     * @param string $page
     * @param string $field
     * @return string
     * @throws signature_exception
     */
    private static function annotate(string $page, string $field): string {
        if (!str_contains($page, '/Annots')) {
            return pdf_structure::extend($page, "/Annots [{$field}]");
        }
        $result = preg_replace('/\/Annots\s*\[/', "/Annots [{$field} ", $page, 1, $count);
        if (!$count) {
            throw new signature_exception(get_string('problem:pdfannotations', 'tool_certledger'));
        }
        return $result;
    }
}
