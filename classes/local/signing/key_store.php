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

use tool_certledger\event\signing_key_created;
use tool_certledger\event\signing_key_withdrawn;
use tool_certledger\local\canonical_json;
use tool_certledger\local\chain;

/**
 * Creates, replaces and withdraws the keys of the site. Every step is an entry in the ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class key_store {
    /** @var string */
    public const TABLE = 'tool_certledger_keys';

    /** @var string[] Status that follows from the last entry about a key */
    private const STATUS = ['keycreated' => 'active', 'keyretired' => 'retired', 'keywithdrawn' => 'withdrawn'];

    /**
     * Creates new keys. The ones used until now sign nothing more, but what they signed stays valid.
     */
    public static function replace(): void {
        global $DB;
        // Making an RSA key takes a moment, so the ledger is not locked in the meantime.
        $keys = array_map(signing_key::generate(...), signing_key::ALGORITHMS);
        $records = chain::exclusive(function () use ($keys, $DB): array {
            foreach ($DB->get_records(self::TABLE, ['status' => 'active'], 'id') as $record) {
                self::end($record, 'retired');
            }
            $records = [];
            foreach ($keys as $key) {
                $record = (object) [
                    'kid' => $key->id(),
                    'algorithm' => $key->algorithm,
                    'publickey' => canonical_json::encode($key->jwk),
                    'secret' => $key->secret,
                    'status' => 'active',
                    'timecreated' => \core\di::get(\core\clock::class)->time(),
                    'timeended' => 0,
                ];
                $record->id = $DB->insert_record(self::TABLE, $record);
                chain::append(0, 'keycreated', ['kid' => $record->kid]);
                $records[] = $record;
            }
            return $records;
        });
        foreach ($records as $record) {
            signing_key_created::create_from_key($record)->trigger();
        }
    }

    /**
     * Withdraws a key that others may know. Everything it signed becomes invalid.
     *
     * @param int $id
     * @throws \moodle_exception
     */
    public static function withdraw(int $id): void {
        $record = chain::exclusive(function () use ($id): \stdClass {
            global $DB;
            $record = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
            if ($record->status === 'withdrawn') {
                throw new \moodle_exception('error:keywithdrawn', 'tool_certledger');
            }
            self::end($record, 'withdrawn');
            return $record;
        });
        signing_key_withdrawn::create_from_key($record)->trigger();
    }

    /**
     * All keys, newest first.
     *
     * @return \stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records(self::TABLE, null, 'id DESC');
    }

    /**
     * Whether there is a key for every file to download. Wallets need another one, see has().
     *
     * @return bool
     */
    public static function is_ready(): bool {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal([signing_key::EDDSA, signing_key::RS256]);
        return $DB->count_records_select(self::TABLE, "status = 'active' AND algorithm $insql", $params) === count($params);
    }

    /**
     * Whether there is a key that signs with an algorithm.
     *
     * @param string $algorithm
     * @return bool
     */
    public static function has(string $algorithm): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['status' => 'active', 'algorithm' => $algorithm]);
    }

    /**
     * The key that signs.
     *
     * @param string $algorithm
     * @return signing_key
     * @throws \moodle_exception If there is none
     */
    public static function current(string $algorithm): signing_key {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['status' => 'active', 'algorithm' => $algorithm]);
        if (!$record) {
            throw new \moodle_exception('error:nokey', 'tool_certledger');
        }
        return self::from_record($record);
    }

    /**
     * The keys whose signatures are valid, including those that no longer sign.
     *
     * @return signing_key[]
     */
    public static function published(): array {
        global $DB;
        $records = $DB->get_records_select(self::TABLE, 'status <> ?', ['withdrawn'], 'id DESC');
        return array_values(array_map(self::from_record(...), $records));
    }

    /**
     * Compares the keys with the ledger.
     *
     * @return string[] One line per problem
     */
    public static function check(): array {
        global $DB;
        $expected = [];
        [$insql, $params] = $DB->get_in_or_equal(array_keys(self::STATUS));
        $select = "issueid = 0 AND action $insql";
        foreach ($DB->get_records_select(chain::TABLE, $select, $params, 'seq', 'id, action, details') as $entry) {
            $expected[json_decode($entry->details)->kid] = self::STATUS[$entry->action];
        }
        $problems = [];
        foreach ($DB->get_records(self::TABLE, null, 'id') as $record) {
            if (self::from_record($record)->id() !== $record->kid || $record->status !== ($expected[$record->kid] ?? null)) {
                $problems[] = get_string('ledgerproblem:key', 'tool_certledger', $record->kid);
            }
            unset($expected[$record->kid]);
        }
        foreach (array_keys($expected) as $kid) {
            $problems[] = get_string('ledgerproblem:keygone', 'tool_certledger', $kid);
        }
        return $problems;
    }

    /**
     * Ends the use of a key and deletes its private part.
     *
     * @param \stdClass $record
     * @param string $status retired or withdrawn
     */
    private static function end(\stdClass $record, string $status): void {
        global $DB;
        $record->status = $status;
        $record->secret = null;
        $record->timeended = \core\di::get(\core\clock::class)->time();
        $DB->update_record(self::TABLE, $record);
        chain::append(0, 'key' . $status, ['kid' => $record->kid]);
    }

    /**
     * Reads a key.
     *
     * @param \stdClass $record
     * @return signing_key
     */
    private static function from_record(\stdClass $record): signing_key {
        return new signing_key($record->algorithm, (array) json_decode($record->publickey, true), $record->secret);
    }
}
