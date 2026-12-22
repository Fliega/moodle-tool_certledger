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

namespace tool_certledger\local\signing;

use tool_certledger\local\chain;
use tool_certledger\local\ledger;

/**
 * Published lists that tell verifiers which credentials are revoked.
 *
 * A list is one bit for each of many credentials. The position of a credential is random and only written in the signed file, so
 * the list does not show who it is about, and the site does not learn which credential is being checked.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class status_list {
    /** @var int Entries in a list; the W3C demands at least this many */
    public const SIZE = 131072;

    /** @var int Credentials in a list. The rest stays free, so that a random place is found quickly */
    private const CAPACITY = 65536;

    /** @var int Seconds for which verifiers may keep a list */
    public const TTL = 300;

    /**
     * The position of a credential. It is chosen when the first signed file is made.
     *
     * @param int $issueid
     * @return int Counted over all lists
     */
    public static function index(int $issueid): int {
        global $DB;
        $index = $DB->get_field(ledger::TABLE, 'statusindex', ['id' => $issueid], MUST_EXIST);
        return $index !== null ? (int) $index : chain::exclusive(function () use ($issueid, $DB): int {
            $index = $DB->get_field(ledger::TABLE, 'statusindex', ['id' => $issueid], MUST_EXIST);
            if ($index !== null) {
                return (int) $index;
            }
            $list = intdiv($DB->count_records_select(ledger::TABLE, 'statusindex IS NOT NULL'), self::CAPACITY);
            do {
                $index = $list * self::SIZE + random_int(0, self::SIZE - 1);
            } while ($DB->record_exists(ledger::TABLE, ['statusindex' => $index]));
            $DB->set_field(ledger::TABLE, 'statusindex', $index, ['id' => $issueid]);
            // Not by the person who is logged in: that is the recipient, and entries stay after erasure.
            chain::append($issueid, 'statusindex', ['index' => $index], 0);
            return $index;
        });
    }

    /**
     * The entry for a W3C credential.
     *
     * @param int $index
     * @return string[]
     */
    public static function w3c_entry(int $index): array {
        $url = self::url(intdiv($index, self::SIZE));
        $position = (string) ($index % self::SIZE);
        return [
            'id' => "{$url}#{$position}",
            'type' => 'BitstringStatusListEntry',
            'statusPurpose' => 'revocation',
            'statusListIndex' => $position,
            'statusListCredential' => $url,
        ];
    }

    /**
     * The entry for an SD-JWT.
     *
     * @param int $index
     * @return array
     */
    public static function token_entry(int $index): array {
        $uri = self::url(intdiv($index, self::SIZE), true);
        return ['status_list' => ['idx' => $index % self::SIZE, 'uri' => $uri]];
    }

    /**
     * Whether a list exists. The first one always does.
     *
     * @param int $list
     * @return bool
     */
    public static function exists(int $list): bool {
        global $DB;
        return $list === 0 || ($list > 0
            && $DB->record_exists_select(ledger::TABLE, 'statusindex >= ? AND statusindex < ?', self::range($list)));
    }

    /**
     * A list as W3C credential (Bitstring Status List 1.0).
     *
     * @param int $list
     * @return array
     */
    public static function credential(int $list): array {
        $now = \core\di::get(\core\clock::class)->time();
        $key = key_store::current(signing_key::EDDSA);
        return data_integrity::sign([
            '@context' => ['https://www.w3.org/ns/credentials/v2'],
            'id' => self::url($list),
            'type' => ['VerifiableCredential', 'BitstringStatusListCredential'],
            'issuer' => issuer::id(),
            'validFrom' => encoder::datetime($now),
            'credentialSubject' => [
                'id' => self::url($list) . '#list',
                'type' => 'BitstringStatusList',
                'statusPurpose' => 'revocation',
                'encodedList' => 'u' . encoder::base64url(gzencode(self::bits(self::revoked($list), self::SIZE, true), 9)),
            ],
        ], $key, issuer::method($key), $now);
    }

    /**
     * A list as signed token (IETF Token Status List).
     *
     * @param int $list
     * @return string
     */
    public static function token(int $list): string {
        // Wallets and those who check them often know only ES256.
        $key = key_store::current(key_store::has(signing_key::ES256) ? signing_key::ES256 : signing_key::EDDSA);
        return jwt::sign([
            'sub' => self::url($list, true),
            'iss' => issuer::id(),
            'iat' => \core\di::get(\core\clock::class)->time(),
            'ttl' => self::TTL,
            'status_list' => [
                'bits' => 1,
                'lst' => encoder::base64url(gzcompress(self::bits(self::revoked($list), self::SIZE, false), 9)),
            ],
        ], $key, ['typ' => 'statuslist+jwt', 'kid' => $key->id()]);
    }

    /**
     * Sets bits.
     *
     * @param int[] $positions
     * @param int $size Number of bits
     * @param bool $highfirst Whether position 0 is the highest bit of the first byte (W3C) or the lowest (IETF)
     * @return string
     */
    public static function bits(array $positions, int $size, bool $highfirst): string {
        $bytes = str_repeat("\0", intdiv($size + 7, 8));
        foreach ($positions as $position) {
            $byte = intdiv($position, 8);
            $bit = $highfirst ? 7 - $position % 8 : $position % 8;
            $bytes[$byte] = chr(ord($bytes[$byte]) | 1 << $bit);
        }
        return $bytes;
    }

    /**
     * Positions of the revoked credentials. An entry in the ledger counts, even if someone changed the status afterwards.
     *
     * @param int $list
     * @return int[]
     */
    private static function revoked(int $list): array {
        global $DB;
        $sql = "SELECT i.statusindex
                  FROM {tool_certledger_issues} i
                 WHERE i.statusindex >= ? AND i.statusindex < ?
                   AND (i.status = ? OR EXISTS (
                       SELECT 1 FROM {tool_certledger_log} l WHERE l.issueid = i.id AND l.action = ?))";
        $indexes = $DB->get_fieldset_sql($sql, [...self::range($list), 'revoked', 'revoked']);
        return array_map(fn($index): int => (int) $index % self::SIZE, $indexes);
    }

    /**
     * First position of a list and of the one after it.
     *
     * @param int $list
     * @return int[]
     */
    private static function range(int $list): array {
        return [$list * self::SIZE, ($list + 1) * self::SIZE];
    }

    /**
     * Address of a list.
     *
     * @param int $list
     * @param bool $token
     * @return string
     */
    private static function url(int $list, bool $token = false): string {
        $params = ['list' => $list] + ($token ? ['format' => 'jwt'] : []);
        return (new \moodle_url('/admin/tool/certledger/status.php', $params))->out(false);
    }
}
