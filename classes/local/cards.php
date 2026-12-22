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

use tool_certledger\local\credits\report;
use tool_certledger\local\integration\standing;
use tool_certledger\local\signing\card_token;

/**
 * Data for smartcards, for a card printer or whoever writes the chips.
 *
 * The plugin cannot write chips itself. That needs hardware and the keys of the cards, which do not belong into Moodle.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cards {
    /** @var string[] Beginnings of addresses that have a number in NDEF */
    private const PREFIXES = ['https://www.' => "\x02", 'https://' => "\x04", 'http://www.' => "\x01", 'http://' => "\x03"];

    /** @var string[] Columns that are the same as in other lists */
    private const DETAILS = ['recipient', 'idnumber', 'credential', 'issuer', 'issued', 'expires', 'code'];

    /**
     * Headings of the columns. They do not depend on the language, as programs read the file.
     *
     * @return string[]
     */
    public static function columns(): array {
        $names = [...self::DETAILS, 'url', 'ndef', 'token'];
        return array_combine($names, $names);
    }

    /**
     * The credentials that count now, one at a time.
     *
     * @param int $templateid
     * @param int $since Only those issued from then on
     * @return \Generator
     */
    public static function rows(int $templateid, int $since = 0): \Generator {
        global $DB;
        $sql = "SELECT i.*, u.idnumber
                  FROM {tool_certledger_issues} i
                  JOIN {user} u ON u.id = i.userid
                 WHERE i.templateid = :templateid AND i.timeissued >= :since AND i.status = :status
              ORDER BY i.timeissued, i.id";
        $issues = $DB->get_recordset_sql($sql, ['templateid' => $templateid, 'since' => $since, 'status' => 'active']);
        foreach ($issues as $issue) {
            if (!standing::of_credential($issue)->granted()) {
                continue;
            }
            $url = sharing::public_url($issue->code, (int) $issue->tenantid)->out(false);
            yield array_merge(array_fill_keys(self::DETAILS, ''), array_intersect_key(
                report::row($issue),
                array_flip(self::DETAILS)
            )) + [
                'url' => $url,
                'ndef' => strtoupper(bin2hex(self::ndef_file($url))),
                'token' => card_token::make($issue),
            ];
        }
        $issues->close();
    }

    /**
     * The content of the NDEF file of a card (NFC Forum Type 4 Tag), so that a phone opens the address.
     *
     * @param string $url
     * @return string Two bytes with the length, then a message with one record
     */
    public static function ndef_file(string $url): string {
        $payload = "\0" . $url;
        foreach (self::PREFIXES as $prefix => $number) {
            if (str_starts_with($url, $prefix)) {
                $payload = $number . substr($url, strlen($prefix));
                break;
            }
        }
        // First and last record, of a well-known type; the length has one byte in a short record and four in others.
        $length = strlen($payload);
        $message = ($length < 256 ? "\xd1\x01" . chr($length) : "\xc1\x01" . pack('N', $length)) . 'U' . $payload;
        return pack('n', strlen($message)) . $message;
    }
}
