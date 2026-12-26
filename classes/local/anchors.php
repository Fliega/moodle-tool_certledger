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

use tool_certledger\local\pades\time_stamp;

/**
 * Time stamps for the last hash of the ledger, from an authority outside of the site.
 *
 * Whoever controls the database can write the whole ledger again, but cannot get a time stamp for a day that has passed.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class anchors {
    /** @var string */
    public const TABLE = 'tool_certledger_anchors';

    /**
     * Whether the ledger gets time stamps.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return time_stamp::is_enabled() && get_config('tool_certledger', 'anchorledger');
    }

    /**
     * Gets a time stamp for the last entry, unless it has one.
     *
     * @return \stdClass|null The new record
     * @throws pades\signature_exception
     */
    public static function create(): ?\stdClass {
        global $DB;
        $head = chain::head();
        if (!$head || $DB->record_exists(self::TABLE, ['seq' => $head->seq])) {
            return null;
        }
        $token = time_stamp::request($head->entryhash);
        $stamp = time_stamp::read($token, $head->entryhash);
        $anchor = (object) [
            'seq' => $head->seq,
            'entryhash' => $head->entryhash,
            'token' => base64_encode($token),
            'authority' => \core_text::substr($stamp->authority, 0, 255),
            'timestamped' => $stamp->time,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ];
        $anchor->id = $DB->insert_record(self::TABLE, $anchor);
        return $anchor;
    }

    /**
     * The latest time stamp.
     *
     * @return \stdClass|null
     */
    public static function latest(): ?\stdClass {
        global $DB;
        $anchors = $DB->get_records(self::TABLE, null, 'seq DESC', '*', 0, 1);
        return reset($anchors) ?: null;
    }

    /**
     * Compares all time stamps with the ledger.
     *
     * @return string[] One line per problem
     */
    public static function check(): array {
        global $DB;
        $problems = [];
        $sql = "SELECT a.*, l.entryhash AS currenthash
                  FROM {" . self::TABLE . "} a
             LEFT JOIN {" . chain::TABLE . "} l ON l.seq = a.seq
              ORDER BY a.seq";
        $anchors = $DB->get_recordset_sql($sql);
        foreach ($anchors as $anchor) {
            if (!self::is_valid($anchor)) {
                $problems[] = get_string('ledgerproblem:stamp', 'tool_certledger', $anchor->seq);
            } else if ($anchor->currenthash !== $anchor->entryhash) {
                $problems[] = get_string('ledgerproblem:stamped', 'tool_certledger', [
                    'entry' => $anchor->seq,
                    'time' => gmdate('Y-m-d H:i:s', (int) $anchor->timestamped) . ' UTC',
                ]);
            }
        }
        $anchors->close();
        return $problems;
    }

    /**
     * Whether a token belongs to the hash.
     *
     * @param \stdClass $anchor
     * @return bool
     */
    private static function is_valid(\stdClass $anchor): bool {
        try {
            $stamp = time_stamp::read((string) base64_decode($anchor->token), $anchor->entryhash);
            return $stamp && $stamp->time === (int) $anchor->timestamped;
        } catch (\UnexpectedValueException) {
            return false;
        }
    }
}
