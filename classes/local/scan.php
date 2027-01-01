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

namespace tool_certledger\local;

use tool_certledger\local\pades\signature;

/**
 * Compares a PDF file with the ledger and checks its signatures. The file can come from anyone and is not stored.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scan {
    /** @var string Exactly the file that was issued */
    public const ISSUED = 'issued';

    /** @var string An issued file to which something was added */
    public const EXTENDED = 'extended';

    /** @var string Not in the ledger */
    public const NOT_ISSUED = 'notissued';

    /** @var int Bytes */
    private const MAX_SIZE = 20 * 1024 * 1024;

    /** @var int A file can have been saved many times; issued files end at the first or second end mark */
    private const MAX_ENDS = 10;

    /** @var string Things in a PDF file that run or open something */
    private const ACTIVE = '/\/(JavaScript|Launch|EmbeddedFile|RichMedia|XFA)\b/';

    /**
     * Constructor.
     *
     * @param string $verdict ISSUED, EXTENDED or NOT_ISSUED
     * @param \stdClass|null $issue The credential, if there is one
     * @param signature[] $signatures
     * @param bool $active Whether the file has scripts, attachments or the like. False can also mean that they are hidden
     */
    private function __construct(
        /** @var string */
        public readonly string $verdict,
        /** @var \stdClass|null */
        public readonly ?\stdClass $issue,
        /** @var signature[] */
        public readonly array $signatures,
        /** @var bool */
        public readonly bool $active,
    ) {
    }

    /**
     * Reads a file that was just uploaded.
     *
     * @param array $file Entry of PHP's list of uploaded files
     * @return string
     * @throws \moodle_exception If there is no usable file
     */
    public static function read_upload(array $file): string {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (is_array($error) || $error === UPLOAD_ERR_NO_FILE) {
            throw new \moodle_exception('error:nofile', 'tool_certledger');
        }
        $toolarge = in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > self::max_size();
        if ($toolarge) {
            throw new \moodle_exception('error:toolarge', 'tool_certledger', '', display_size(self::max_size()));
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \moodle_exception('error:upload', 'tool_certledger');
        }
        $content = (string) file_get_contents($file['tmp_name']);
        if (!self::is_pdf($content)) {
            throw new \moodle_exception('error:notpdf', 'tool_certledger');
        }
        return $content;
    }

    /**
     * How large a file can be. The server can allow less than this plugin.
     *
     * @return int Bytes
     */
    public static function max_size(): int {
        return min(self::MAX_SIZE, get_max_upload_file_size());
    }

    /**
     * Whether a file looks like a PDF file.
     *
     * @param string $content
     * @return bool
     */
    private static function is_pdf(string $content): bool {
        return str_contains(substr($content, 0, 1024), '%PDF-');
    }

    /**
     * Examines a file.
     *
     * @param string $pdf
     * @return self
     */
    public static function examine(string $pdf): self {
        $issue = self::find([hash('sha256', $pdf)]);
        $verdict = $issue ? self::ISSUED : self::NOT_ISSUED;
        if (!$issue && $issue = self::find(self::earlier_versions($pdf))) {
            $verdict = self::EXTENDED;
        }
        return new self($verdict, $issue, signature::read_all($pdf), (bool) preg_match(self::ACTIVE, $pdf));
    }

    /**
     * Finds the credential of a file.
     *
     * @param string[] $hashes
     * @return \stdClass|null
     */
    private static function find(array $hashes): ?\stdClass {
        global $DB;
        if (!$hashes) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal($hashes);
        $issues = $DB->get_records_select(ledger::TABLE, "filehash {$insql}", $params, 'id', '*', 0, 1);
        return reset($issues) ?: null;
    }

    /**
     * Hashes of what the file may have been before something was added: programs add changes at the end.
     *
     * @param string $pdf
     * @return string[]
     */
    private static function earlier_versions(string $pdf): array {
        $hashes = [];
        $context = hash_init('sha256');
        $done = 0;
        for ($i = 0; $i < self::MAX_ENDS && ($end = strpos($pdf, '%%EOF', $done)) !== false; $i++) {
            $end += strlen('%%EOF');
            hash_update($context, substr($pdf, $done, $end - $done));
            $done = $end;
            // Some programs end a file with a line break and some do not, so each ending that fits is a possible original.
            // With hash_copy(), the file is not read from the start for each of them.
            foreach (['', "\n", "\r", "\r\n"] as $newline) {
                if (substr($pdf, $end, strlen($newline)) === $newline) {
                    $version = hash_copy($context);
                    hash_update($version, $newline);
                    $hashes[] = hash_final($version);
                }
            }
        }
        return $hashes;
    }
}
