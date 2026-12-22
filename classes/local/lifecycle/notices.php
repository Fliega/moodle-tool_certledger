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

namespace tool_certledger\local\lifecycle;

use tool_certledger\local\ledger;
use tool_certledger\task\notify_recipient;

/**
 * Tells recipients before and after their credentials expire.
 *
 * What was sent is written down, so nobody gets the same message twice.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notices {
    /** @var string What was already done for a credential */
    public const TABLE = 'tool_certledger_notices';

    /** @var int Seconds after which nobody is told any more that something has expired, for example after an upgrade */
    public const LATE = 30 * DAYSECS;

    /** @var string Credentials (i) that no newer one from the same template has taken the place of */
    public const NOT_REPLACED = "NOT EXISTS (
        SELECT 1
          FROM {tool_certledger_issues} newer
         WHERE newer.templateid = i.templateid AND newer.userid = i.userid AND newer.status = 'active' AND newer.id > i.id)";

    /**
     * Queues the messages that are due.
     *
     * @return int Number of messages
     */
    public static function send(): int {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $days = self::days();
        $sql = "SELECT i.id, i.userid, i.timeissued, i.timeexpires, i.graceuntil
                  FROM {tool_certledger_issues} i
                  JOIN {user} u ON u.id = i.userid
                 WHERE i.status = 'active' AND i.timeexpires > 0 AND i.timeexpires <= :horizon
                       AND (i.timeexpires > :late OR i.graceuntil > :lategrace)
                       AND u.deleted = 0 AND u.suspended = 0
                       AND " . self::NOT_REPLACED;
        $issues = $DB->get_recordset_sql($sql, [
            'horizon' => $now + ($days ? max($days) : 0) * DAYSECS,
            'late' => $now - self::LATE,
            'lategrace' => $now - self::LATE,
        ]);
        $sent = 0;
        foreach ($issues as $issue) {
            $kind = self::kind($issue, $days, $now);
            if (!$kind || self::is_marked((int) $issue->id, $kind)) {
                continue;
            }
            $transaction = $DB->start_delegated_transaction();
            self::mark((int) $issue->id, $kind);
            notify_recipient::queue($issue, in_array($kind, ['grace', 'expired'], true) ? $kind : 'expiring');
            $transaction->allow_commit();
            $sent++;
        }
        $issues->close();
        return $sent;
    }

    /**
     * How many days before the expiry messages are sent.
     *
     * @return int[] From low to high
     */
    public static function days(): array {
        $values = explode(',', (string) get_config('tool_certledger', 'expirynotices'));
        $days = array_unique(array_filter(array_map('intval', $values), fn(int $day): bool => $day > 0));
        sort($days);
        return $days;
    }

    /**
     * The message that fits now. Someone who gets a credential for ten days is not told at once that it expires within 30.
     *
     * @param \stdClass $issue
     * @param int[] $days From low to high
     * @param int $now
     * @return string|null grace, expired, or expiry with the number of days; null if there is nothing to say
     */
    private static function kind(\stdClass $issue, array $days, int $now): ?string {
        if ($issue->timeexpires <= $now) {
            return $issue->graceuntil > $now ? 'grace' : 'expired';
        }
        foreach ($days as $day) {
            $from = $issue->timeexpires - $day * DAYSECS;
            if ($from <= $now) {
                return $from > $issue->timeissued ? "expiry{$day}" : null;
            }
        }
        return null;
    }

    /**
     * Whether something was already done for a credential.
     *
     * @param int $issueid
     * @param string $kind
     * @return bool
     */
    public static function is_marked(int $issueid, string $kind): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['issueid' => $issueid, 'kind' => $kind]);
    }

    /**
     * Writes down that something was done for a credential.
     *
     * @param int $issueid
     * @param string $kind
     */
    public static function mark(int $issueid, string $kind): void {
        global $DB;
        $DB->insert_record(self::TABLE, (object) [
            'issueid' => $issueid,
            'kind' => $kind,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
    }
}
