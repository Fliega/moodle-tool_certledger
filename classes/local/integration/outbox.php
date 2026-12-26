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

namespace tool_certledger\local\integration;

use tool_certledger\local\ledger;

/**
 * Messages for webhooks that wait to be sent.
 *
 * They are written in the transaction that changes the credential, so none gets lost and issuing never waits for another system.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outbox {
    /** @var string */
    public const TABLE = 'tool_certledger_deliveries';

    /** @var int[] Minutes to wait after each failed attempt. After the last one, the message is given up; this takes three days */
    private const DELAYS = [1, 5, 30, 120, 300, 600, 840, 1200, 1440];

    /** @var int Seconds to wait for an answer */
    private const TIMEOUT = 10;

    /** @var int Seconds for each connection in a run, so that a slow one does not hold up the others */
    private const BUDGET = 20;

    /** @var int Messages for each connection in a run */
    private const BATCH = 500;

    /** @var int How long finished messages are listed */
    private const KEEP = 30 * DAYSECS;

    /**
     * Queues a message for every webhook that wants to know about a credential. Call this in the transaction of the change.
     *
     * @param int $issueid
     * @param int $tenantid 0 for the site itself
     * @param string $action issued, grace, expired, revoked or erased
     */
    public static function queue(int $issueid, int $tenantid, string $action): void {
        global $DB;
        $select = 'way = :way AND enabled = 1 AND (tenantid IS NULL OR tenantid = :tenantid)';
        $params = ['way' => connections::WEBHOOK, 'tenantid' => $tenantid];
        $now = \core\di::get(\core\clock::class)->time();
        foreach ($DB->get_fieldset_select(connections::TABLE, 'id', $select, $params) as $connectionid) {
            $DB->insert_record(self::TABLE, (object) [
                'connectionid' => $connectionid,
                'issueid' => $issueid,
                'action' => $action,
                'status' => 'pending',
                'attempts' => 0,
                'nextattempt' => $now,
                'timecreated' => $now,
                'timeclosed' => 0,
            ]);
        }
    }

    /**
     * Queues messages for credentials that have expired, or whose grace period has ended, since the last call.
     *
     * @return int Number of credentials
     */
    public static function queue_expired(): int {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $since = (int) get_config('tool_certledger', 'expirychecked');
        $count = 0;
        $transaction = $DB->start_delegated_transaction();
        if ($since && $DB->record_exists(connections::TABLE, ['way' => connections::WEBHOOK, 'enabled' => 1])) {
            $select = "status = 'active' AND ((timeexpires > :since AND timeexpires <= :now)
                       OR (graceuntil > :gracesince AND graceuntil <= :gracenow))";
            $params = ['since' => $since, 'now' => $now, 'gracesince' => $since, 'gracenow' => $now];
            $issues = $DB->get_recordset_select(ledger::TABLE, $select, $params, 'id');
            foreach ($issues as $issue) {
                self::queue((int) $issue->id, (int) $issue->tenantid, ledger::status($issue));
                $count++;
            }
            $issues->close();
        }
        set_config('expirychecked', $now, 'tool_certledger');
        $transaction->allow_commit();
        return $count;
    }

    /**
     * Sends what is due.
     *
     * @return int[] Number of messages that were sent and that failed
     */
    public static function send(): array {
        global $DB;
        $result = ['sent' => 0, 'failed' => 0];
        $now = \core\di::get(\core\clock::class)->time();
        foreach ($DB->get_records(connections::TABLE, ['way' => connections::WEBHOOK, 'enabled' => 1], 'id') as $connection) {
            $end = microtime(true) + self::BUDGET;
            $select = "connectionid = :connectionid AND status = 'pending' AND nextattempt <= :now";
            $params = ['connectionid' => $connection->id, 'now' => $now];
            foreach ($DB->get_records_select(self::TABLE, $select, $params, 'nextattempt, id', '*', 0, self::BATCH) as $delivery) {
                try {
                    self::deliver($connection, $delivery);
                    $result['sent']++;
                } catch (delivery_exception $e) {
                    self::postpone($delivery, $e->reason);
                    $result['failed']++;
                    if ($e->unreachable) {
                        break;
                    }
                }
                if (microtime(true) > $end) {
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * Sends messages again that were given up.
     *
     * @param int $connectionid
     */
    public static function retry(int $connectionid): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $sql = "UPDATE {tool_certledger_deliveries}
                   SET status = 'pending', attempts = 0, nextattempt = :now, timeclosed = 0
                 WHERE connectionid = :connectionid AND status = 'failed'";
        $DB->execute($sql, ['now' => $now, 'connectionid' => $connectionid]);
    }

    /**
     * Forgets messages that were finished some time ago.
     */
    public static function clean(): void {
        global $DB;
        $before = \core\di::get(\core\clock::class)->time() - self::KEEP;
        $DB->delete_records_select(self::TABLE, "status <> 'pending' AND timeclosed < ?", [$before]);
    }

    /**
     * Sends a message without a credential.
     *
     * @param \stdClass $connection
     * @throws delivery_exception
     */
    public static function test(\stdClass $connection): void {
        $id = 'test_' . bin2hex(random_bytes(8));
        transport::post($connection, $id, message::test(), 'application/json', self::TIMEOUT);
    }

    /**
     * Sends one message.
     *
     * @param \stdClass $connection
     * @param \stdClass $delivery
     * @throws delivery_exception
     */
    private static function deliver(\stdClass $connection, \stdClass $delivery): void {
        global $DB;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $delivery->issueid]);
        if (!$issue) {
            throw new delivery_exception(get_string('problem:credentialgone', 'tool_certledger'));
        }
        $body = message::make($connection, $issue, $delivery->action, (int) $delivery->timecreated);
        $id = "msg_{$connection->id}_{$delivery->id}";
        transport::post($connection, $id, $body, 'application/json', self::TIMEOUT);
        self::close($delivery, 'delivered', null);
    }

    /**
     * Notes a failed attempt.
     *
     * @param \stdClass $delivery
     * @param string $reason
     */
    private static function postpone(\stdClass $delivery, string $reason): void {
        global $DB;
        $delay = self::DELAYS[(int) $delivery->attempts] ?? null;
        if ($delay === null) {
            self::close($delivery, 'failed', $reason);
            return;
        }
        $DB->update_record(self::TABLE, (object) [
            'id' => $delivery->id,
            'attempts' => $delivery->attempts + 1,
            'nextattempt' => \core\di::get(\core\clock::class)->time() + $delay * MINSECS,
            'lasterror' => $reason,
        ]);
    }

    /**
     * Notes that a message will not be sent again.
     *
     * @param \stdClass $delivery
     * @param string $status delivered or failed
     * @param string|null $reason
     */
    private static function close(\stdClass $delivery, string $status, ?string $reason): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) [
            'id' => $delivery->id,
            'status' => $status,
            'attempts' => $delivery->attempts + 1,
            'lasterror' => $reason,
            'timeclosed' => \core\di::get(\core\clock::class)->time(),
        ]);
    }
}
