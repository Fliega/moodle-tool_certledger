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

namespace tool_certledger\local\approval;

use tool_certledger\local\chain;
use tool_certledger\local\ledger;

/**
 * Compares requests and decisions with the chain.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit {
    /**
     * Checks all requests.
     *
     * @return string[] One line per problem
     */
    public static function check(): array {
        return array_values(array_unique([...self::check_entries(), ...self::check_records(), ...self::check_issues()]));
    }

    /**
     * Looks up the record of every entry in the chain. More records than entries mean that some were added.
     *
     * @return string[]
     */
    private static function check_entries(): array {
        global $DB;
        $problems = [];
        $count = ['requested' => 0, 'approved' => 0, 'rejected' => 0, 'requesterased' => 0];
        [$insql, $params] = $DB->get_in_or_equal(array_keys($count));
        $entries = $DB->get_recordset_select(chain::TABLE, "issueid = 0 AND action $insql", $params, 'seq');
        foreach ($entries as $entry) {
            $count[$entry->action]++;
            $details = json_decode($entry->details, true);
            $request = $DB->get_record(requests::TABLE, ['id' => $details['request']]);
            $matches = $request && match ($entry->action) {
                'requested' => self::request_matches($request, $entry, $details),
                'requesterased' => $request->claims === null && !$request->userid,
                default => self::decision_matches($entry, $details),
            };
            if (!$matches) {
                $problems[] = get_string('ledgerproblem:request', 'tool_certledger', $details['request']);
            }
        }
        $entries->close();

        if ($DB->count_records(requests::TABLE) !== $count['requested']) {
            $problems[] = get_string('ledgerproblem:requests', 'tool_certledger');
        }
        if ($DB->count_records_select(requests::TABLE, 'claims IS NULL') !== $count['requesterased']) {
            $problems[] = get_string('ledgerproblem:requestserased', 'tool_certledger');
        }
        if ($DB->count_records(requests::SIGNOFFS) !== $count['approved'] + $count['rejected']) {
            $problems[] = get_string('ledgerproblem:decisions', 'tool_certledger');
        }
        return $problems;
    }

    /**
     * Compares a request with its first entry.
     *
     * @param \stdClass $request
     * @param \stdClass $entry
     * @param array $details Of the entry
     * @return bool
     */
    private static function request_matches(\stdClass $request, \stdClass $entry, array $details): bool {
        $same = (int) $request->templateid === $details['template']
            && (int) $request->requesterid === (int) $entry->actorid
            && (int) $request->timecreated === (int) $entry->timecreated;
        if ($request->claims === null) {
            return $same;
        }
        return $same && requests::digests($request) === $details['digests']
            && (requests::details($request)['recipientid'] ?? null) === (string) $request->userid;
    }

    /**
     * Whether a decision is there as it was made.
     *
     * @param \stdClass $entry
     * @param array $details Of the entry
     * @return bool
     */
    private static function decision_matches(\stdClass $entry, array $details): bool {
        global $DB;
        return $DB->record_exists(requests::SIGNOFFS, [
            'requestid' => $details['request'],
            'version' => $details['version'],
            'stage' => $details['stage'],
            'roleid' => $details['role'],
            'userid' => $entry->actorid,
            'decision' => $entry->action,
            'timecreated' => $entry->timecreated,
        ]);
    }

    /**
     * Compares the status of every request with the decisions.
     *
     * @return string[]
     */
    private static function check_records(): array {
        global $DB;
        $problems = [];
        $requests = $DB->get_recordset(requests::TABLE, null, 'id');
        foreach ($requests as $request) {
            $rejected = $DB->record_exists(requests::SIGNOFFS, ['requestid' => $request->id, 'decision' => 'rejected']);
            $expected = match ($request->status) {
                'approved' => !$rejected && $request->issueid && self::request_of((int) $request->issueid) === (int) $request->id,
                'rejected' => $rejected && !$request->issueid,
                'pending' => !$rejected && !$request->issueid && $request->claims !== null,
                'erased' => !$rejected && !$request->issueid && $request->claims === null,
                default => false,
            };
            if (!$expected) {
                $problems[] = get_string('ledgerproblem:request', 'tool_certledger', $request->id);
            }
        }
        $requests->close();
        return $problems;
    }

    /**
     * Looks up the request of every credential that was issued after approval.
     *
     * @return string[]
     */
    private static function check_issues(): array {
        global $DB;
        $problems = [];
        $select = "action = 'issued' AND " . $DB->sql_like('details', '?');
        $entries = $DB->get_recordset_select(chain::TABLE, $select, ['%"request":%'], 'seq');
        foreach ($entries as $entry) {
            $id = json_decode($entry->details, true)['request'];
            $expected = ['id' => $id, 'issueid' => $entry->issueid, 'status' => 'approved'];
            if (!$DB->record_exists(requests::TABLE, $expected)) {
                $problems[] = get_string('ledgerproblem:request', 'tool_certledger', $id);
            }
        }
        $entries->close();
        return $problems;
    }

    /**
     * The request a credential was issued for, as the chain says.
     *
     * @param int $issueid
     * @return int|null
     */
    private static function request_of(int $issueid): ?int {
        global $DB;
        $exists = $DB->record_exists(ledger::TABLE, ['id' => $issueid]);
        $details = $DB->get_field(chain::TABLE, 'details', ['issueid' => $issueid, 'action' => 'issued']);
        return $exists && $details ? json_decode($details, true)['request'] ?? null : null;
    }
}
