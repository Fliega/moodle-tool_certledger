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
 * The PIN that shows the name of the recipient on the public page.
 *
 * It is made when the recipient first looks at the own credentials. After several wrong attempts nobody can try for a while.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pin {
    /** @var int Value of the setting showname */
    public const SHOWNAME_WITH_PIN = 2;

    /** @var int Wrong attempts before a pause */
    public const ATTEMPTS = 5;

    /** @var int Length of the pause in seconds */
    public const PAUSE = 900;

    /** @var int Seconds to wait for another process */
    private const LOCK_TIMEOUT = 10;

    /**
     * Whether the site shows names only with a PIN.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (int) get_config('tool_certledger', 'showname') === self::SHOWNAME_WITH_PIN;
    }

    /**
     * The PIN of a credential, for its recipient. Makes one if there is none yet.
     *
     * @param \stdClass $issue
     * @return string
     */
    public static function get(\stdClass $issue): string {
        return self::decrypt($issue) ?? self::locked((int) $issue->id, fn(\stdClass $issue): string =>
            self::decrypt($issue) ?? self::set((int) $issue->id));
    }

    /**
     * The PIN of a credential, if there is one.
     *
     * @param \stdClass $issue
     * @return string|null Also null if it cannot be read, for example because the site was moved without its secret folder
     */
    public static function decrypt(\stdClass $issue): ?string {
        if (($issue->pin ?? '') === '') {
            return null;
        }
        try {
            return \core\encryption::decrypt($issue->pin);
        } catch (\moodle_exception) {
            return null;
        }
    }

    /**
     * Makes a new PIN. The old one no longer works.
     *
     * @param int $issueid
     */
    public static function renew(int $issueid): void {
        self::locked($issueid, fn(): string => self::set($issueid));
    }

    /**
     * Compares what someone entered with the PIN.
     *
     * @param int $issueid
     * @param string $entered
     * @return string ok, wrong or paused
     */
    public static function check(int $issueid, string $entered): string {
        return self::locked($issueid, function (\stdClass $issue) use ($entered): string {
            global $DB;
            $now = \core\di::get(\core\clock::class)->time();
            if ($issue->pinpauseduntil > $now) {
                return 'paused';
            }
            $pin = self::decrypt($issue);
            $ok = $pin !== null && hash_equals($pin, preg_replace('/\s+/', '', $entered));
            $failures = $ok ? 0 : $issue->pinfailures + 1;
            $pause = $failures >= self::ATTEMPTS;
            $DB->update_record(ledger::TABLE, (object) [
                'id' => $issue->id,
                'pinfailures' => $pause ? 0 : $failures,
                'pinpauseduntil' => $pause ? $now + self::PAUSE : 0,
            ]);
            return $ok ? 'ok' : 'wrong';
        });
    }

    /**
     * Stores a new PIN.
     *
     * @param int $issueid
     * @return string
     */
    private static function set(int $issueid): string {
        global $DB;
        $pin = sprintf('%06d', random_int(0, 999999));
        $DB->update_record(ledger::TABLE, (object) ['id' => $issueid, 'pin' => \core\encryption::encrypt($pin)]);
        return $pin;
    }

    /**
     * Runs work on a credential, one process at a time, so that attempts are all counted.
     *
     * @param int $issueid
     * @param callable $work Gets the current record
     * @return string What the work returns
     * @throws \moodle_exception
     */
    private static function locked(int $issueid, callable $work): string {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('tool_certledger')->get_lock("pin{$issueid}", self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'tool_certledger');
        }
        try {
            return $work($DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST));
        } finally {
            $lock->release();
        }
    }
}
