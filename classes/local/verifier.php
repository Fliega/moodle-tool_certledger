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

use tool_certledger\local\approval\audit;
use tool_certledger\local\signing\key_store;
use tool_certledger\local\tenant\quota;

/**
 * Checks credentials against the hash chain.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verifier {
    /**
     * Finds a credential by its public code.
     *
     * @param string $code
     * @return \stdClass|null
     */
    public static function find(string $code): ?\stdClass {
        global $DB;
        $code = strtolower($code);
        if (!preg_match('/^[0-9a-f]{32}$/', $code)) {
            return null;
        }
        return $DB->get_record(ledger::TABLE, ['code' => $code]) ?: null;
    }

    /**
     * Whether a credential is still as it was issued and its status matches the chain.
     *
     * This looks at the entries of one credential. Only check_chain() finds out whether entries are missing.
     *
     * @param \stdClass $issue
     * @return bool
     */
    public static function is_intact(\stdClass $issue): bool {
        global $DB;
        $entries = $DB->get_records(chain::TABLE, ['issueid' => $issue->id], 'seq');
        $actions = [];
        $held = false;
        foreach ($entries as $entry) {
            if (!hash_equals(chain::hash($entry), $entry->entryhash)) {
                return false;
            }
            $actions[$entry->action] = json_decode($entry->details, true);
            if (in_array($entry->action, ['held', 'released'], true)) {
                $held = $entry->action === 'held';
            }
        }
        return self::payload_matches($issue, $actions['issued'] ?? [])
            && self::status_matches($issue, $actions['revoked'] ?? null)
            && ($issue->filehash ?? null) === ($actions['document']['sha256'] ?? null)
            && self::index_matches($issue, $actions['statusindex'] ?? null)
            && (bool) $issue->legalhold === $held
            && self::claims_match($issue, isset($actions['erased']));
    }

    /**
     * Personal details of a credential.
     *
     * @param int $issueid
     * @return string[] Values by name; empty after erasure
     */
    public static function claims(int $issueid): array {
        global $DB;
        $values = [];
        foreach ($DB->get_fieldset_select(ledger::CLAIMS, 'disclosure', 'issueid = ?', [$issueid]) as $disclosure) {
            if ($claim = claim::from_disclosure($disclosure)) {
                $values[$claim->name] = $claim->value;
            }
        }
        return $values;
    }

    /**
     * Walks through the whole ledger.
     *
     * @return string[] One line per problem
     */
    public static function check_ledger(): array {
        global $DB;
        $problems = [
            ...self::check_chain(),
            ...anchors::check(),
            ...key_store::check(),
            ...audit::check(),
            ...vault::check(),
            ...quota::check(),
        ];

        $issues = $DB->get_recordset(ledger::TABLE, null, 'id');
        foreach ($issues as $issue) {
            if (!self::is_intact($issue)) {
                $problems[] = get_string('ledgerproblem:credential', 'tool_certledger', $issue->id);
            } else if (!document::is_intact($issue)) {
                $problems[] = get_string('ledgerproblem:document', 'tool_certledger', $issue->id);
            }
        }
        $issues->close();

        $sql = "SELECT DISTINCT l.issueid
                  FROM {tool_certledger_log} l
             LEFT JOIN {tool_certledger_issues} i ON i.id = l.issueid
                 WHERE i.id IS NULL AND l.issueid > 0";
        foreach ($DB->get_fieldset_sql($sql) as $issueid) {
            $problems[] = get_string('ledgerproblem:credentialgone', 'tool_certledger', $issueid);
        }
        return $problems;
    }

    /**
     * Checks the links between the entries.
     *
     * @return string[]
     */
    private static function check_chain(): array {
        global $DB;
        $problems = [];
        $previous = chain::GENESIS;
        $seq = 0;
        $entries = $DB->get_recordset(chain::TABLE, null, 'seq');
        foreach ($entries as $entry) {
            $seq++;
            if ((int) $entry->seq !== $seq || $entry->previoushash !== $previous) {
                $problems[] = get_string('ledgerproblem:entryorder', 'tool_certledger', $entry->seq);
                $seq = (int) $entry->seq;
            }
            if (chain::hash($entry) !== $entry->entryhash) {
                $problems[] = get_string('ledgerproblem:entry', 'tool_certledger', $entry->seq);
            }
            $previous = $entry->entryhash;
        }
        $entries->close();
        return $problems;
    }

    /**
     * Compares the payload with the chain, and the columns with the payload.
     *
     * @param \stdClass $issue
     * @param array $issued Details of the entry
     * @return bool
     */
    private static function payload_matches(\stdClass $issue, array $issued): bool {
        if (hash('sha256', $issue->payload) !== ($issued['payloadhash'] ?? null)) {
            return false;
        }
        $payload = json_decode($issue->payload, true);
        return $payload['code'] === $issue->code
            && $payload['issued'] === (int) $issue->timeissued
            && $payload['expires'] === (int) $issue->timeexpires
            && ($payload['graceuntil'] ?? 0) === (int) $issue->graceuntil
            && $payload['template']['credits'] === number_format((float) $issue->credits, 2, '.', '')
            && ($payload['issuer']['tenant'] ?? 0) === (int) $issue->tenantid
            && $payload['template']['id'] === (int) $issue->templateid;
    }

    /**
     * Compares the status with the chain.
     *
     * @param \stdClass $issue
     * @param array|null $revoked Details of the entry, null if there is none
     * @return bool
     */
    private static function status_matches(\stdClass $issue, ?array $revoked): bool {
        if ($revoked === null) {
            return $issue->status === 'active';
        }
        return $issue->status === 'revoked'
            && $issue->revocationreason === $revoked['reason']
            && (int) $issue->timerevoked === $revoked['time'];
    }

    /**
     * Compares the position in the published status list with the chain.
     *
     * @param \stdClass $issue
     * @param array|null $chosen Details of the entry, null if there is none
     * @return bool
     */
    private static function index_matches(\stdClass $issue, ?array $chosen): bool {
        $index = $issue->statusindex ?? null;
        return $chosen === null ? $index === null : $index !== null && (int) $index === $chosen['index'];
    }

    /**
     * Compares the personal details with their digests.
     *
     * @param \stdClass $issue
     * @param bool $erased
     * @return bool
     */
    private static function claims_match(\stdClass $issue, bool $erased): bool {
        global $DB;
        $digests = [];
        foreach ($DB->get_fieldset_select(ledger::CLAIMS, 'disclosure', 'issueid = ?', [$issue->id]) as $disclosure) {
            $digests[] = claim::from_disclosure($disclosure)?->digest();
        }
        sort($digests, SORT_STRING);
        if ($erased) {
            return !$digests && !$issue->userid;
        }
        return $digests === json_decode($issue->payload, true)['digests']
            && (self::claims((int) $issue->id)['recipientid'] ?? null) === (string) $issue->userid;
    }
}
