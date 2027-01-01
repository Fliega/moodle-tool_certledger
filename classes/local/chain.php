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

/**
 * The hash chain: every entry contains the hash of the one before it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chain {
    /** @var string Hash before the first entry */
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** @var string */
    public const TABLE = 'tool_certledger_log';

    /** @var int Seconds to wait for another process */
    private const LOCK_TIMEOUT = 20;

    /**
     * Runs work that adds entries: one process at a time, and all or nothing.
     *
     * @param callable $work
     * @return mixed What the work returns
     * @throws \moodle_exception
     */
    public static function exclusive(callable $work): mixed {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('tool_certledger')->get_lock('chain', self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'tool_certledger');
        }
        $transaction = null;
        try {
            $transaction = $DB->start_delegated_transaction();
            $result = $work();
            $transaction->allow_commit();
            return $result;
        } catch (\Throwable $e) {
            // The rollback throws the exception again itself. The line after it is for failures without an open transaction.
            if ($transaction && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Adds an entry. Only to be called inside exclusive(); the unique position stops a fork in any other case.
     *
     * @param int $issueid
     * @param string $action
     * @param array $details No personal details, entries cannot be deleted
     * @param int|null $actorid Null for the person who is logged in
     * @param int|null $time Time of the record the entry belongs to, if the check of the ledger compares them; null for now
     */
    public static function append(
        int $issueid,
        string $action,
        array $details = [],
        ?int $actorid = null,
        ?int $time = null,
    ): void {
        global $DB;
        $head = self::head();
        $entry = (object) [
            'seq' => $head ? (int) $head->seq + 1 : 1,
            'issueid' => $issueid,
            'action' => $action,
            'actorid' => $actorid ?? self::actor(),
            'details' => canonical_json::encode($details),
            'timecreated' => $time ?? \core\di::get(\core\clock::class)->time(),
            'previoushash' => $head->entryhash ?? self::GENESIS,
        ];
        $entry->entryhash = self::hash($entry);
        $DB->insert_record(self::TABLE, $entry);
    }

    /**
     * The last entry.
     *
     * @return \stdClass|null
     */
    public static function head(): ?\stdClass {
        global $DB;
        $entries = $DB->get_records(self::TABLE, null, 'seq DESC', '*', 0, 1);
        return reset($entries) ?: null;
    }

    /**
     * Calculates the hash of an entry.
     *
     * @param \stdClass $entry
     * @return string
     */
    public static function hash(\stdClass $entry): string {
        return hash('sha256', canonical_json::encode([
            'seq' => (int) $entry->seq,
            'issueid' => (int) $entry->issueid,
            'action' => $entry->action,
            'actorid' => (int) $entry->actorid,
            'details' => $entry->details,
            'timecreated' => (int) $entry->timecreated,
            'previoushash' => $entry->previoushash,
        ]));
    }

    /**
     * Who is acting; 0 for scripts and cron.
     *
     * @return int
     */
    public static function actor(): int {
        global $USER;
        return CLI_SCRIPT && !PHPUNIT_TEST ? 0 : (int) $USER->id;
    }
}
