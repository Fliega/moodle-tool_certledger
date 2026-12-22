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

namespace tool_certledger\local\credits;

use tool_certledger\local\integration\standing;
use tool_certledger\local\ledger;
use tool_certledger\local\verifier;

/**
 * List of the credentials issued in a year, for regulators and professional bodies.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report {
    /** @var string Dates that every program can read and sort */
    private const DATE = '%Y-%m-%d';

    /**
     * Headings of the columns.
     *
     * @return string[]
     */
    public static function columns(): array {
        return [
            'recipient' => get_string('recipient', 'tool_certledger'),
            'idnumber' => get_string('idnumber'),
            'credential' => get_string('credential', 'tool_certledger'),
            'issuer' => get_string('issuer', 'tool_certledger'),
            'credits' => get_string('ceucredits', 'tool_certledger'),
            'issued' => get_string('issuedon', 'tool_certledger'),
            'expires' => get_string('expireson', 'tool_certledger'),
            'status' => get_string('status'),
            'revoked' => get_string('revokedon', 'tool_certledger'),
            'code' => get_string('code', 'tool_certledger'),
        ];
    }

    /**
     * The credentials, one at a time. Revoked and erased ones are part of it, as the list has to be complete.
     *
     * @param credit_year $year
     * @param int $templateid 0 for all
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return \Generator
     */
    public static function rows(credit_year $year, int $templateid = 0, ?int $tenantid = null): \Generator {
        yield from self::period($year->start(), $year->end(), $templateid, $tenantid);
    }

    /**
     * The credentials issued in a period, one at a time.
     *
     * @param int $start
     * @param int $end Not part of the period
     * @param int $templateid 0 for all
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return \Generator
     */
    public static function period(int $start, int $end, int $templateid, ?int $tenantid): \Generator {
        foreach (self::issues($start, $end, $templateid, $tenantid) as $issue) {
            yield self::row($issue);
        }
    }

    /**
     * Records of the credentials issued in a period, with the ID number of the user.
     *
     * @param int $start
     * @param int $end Not part of the period
     * @param int $templateid 0 for all
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return \Generator
     */
    public static function issues(int $start, int $end, int $templateid, ?int $tenantid): \Generator {
        global $DB;
        [$select, $params] = self::filter($start, $end, $templateid, $tenantid);
        $sql = "SELECT i.*, u.idnumber
                  FROM {tool_certledger_issues} i
             LEFT JOIN {user} u ON u.id = i.userid
                 WHERE {$select}
              ORDER BY i.timeissued, i.id";
        $issues = $DB->get_recordset_sql($sql, $params);
        foreach ($issues as $issue) {
            yield $issue;
        }
        $issues->close();
    }

    /**
     * Number of credentials issued in a period.
     *
     * @param int $start
     * @param int $end Not part of the period
     * @param int $templateid 0 for all
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return int
     */
    public static function count(int $start, int $end, int $templateid, ?int $tenantid): int {
        global $DB;
        [$select, $params] = self::filter($start, $end, $templateid, $tenantid);
        return $DB->count_records_sql("SELECT COUNT(1) FROM {tool_certledger_issues} i WHERE {$select}", $params);
    }

    /**
     * Condition for the credentials of a period.
     *
     * @param int $start
     * @param int $end
     * @param int $templateid
     * @param int|null $tenantid
     * @return array SQL and parameters
     */
    private static function filter(int $start, int $end, int $templateid, ?int $tenantid): array {
        $select = 'i.timeissued >= :start AND i.timeissued < :end';
        $params = ['start' => $start, 'end' => $end];
        if ($templateid) {
            $select .= ' AND i.templateid = :templateid';
            $params['templateid'] = $templateid;
        }
        if ($tenantid !== null) {
            $select .= ' AND i.tenantid = :tenantid';
            $params['tenantid'] = $tenantid;
        }
        return [$select, $params];
    }

    /**
     * The credentials that were issued, revoked or erased in a part of the ledger, for other systems.
     *
     * Unlike rows(), headings and status do not depend on the language.
     *
     * @param int $from Last entry of the ledger that is not part of it
     * @param int $to Last entry that is part of it
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return \Generator
     */
    public static function changes(int $from, int $to, ?int $tenantid = null): \Generator {
        global $DB;
        $filter = $tenantid === null ? '' : ' AND i.tenantid = :tenantid';
        $sql = "SELECT i.*, u.idnumber
                  FROM {tool_certledger_issues} i
             LEFT JOIN {user} u ON u.id = i.userid
                 WHERE EXISTS (SELECT 1
                                 FROM {tool_certledger_log} l
                                WHERE l.issueid = i.id AND l.seq > :seqfrom AND l.seq <= :seqto
                                      AND l.action IN ('issued', 'revoked', 'erased')) {$filter}
              ORDER BY i.id";
        $params = ['seqfrom' => $from, 'seqto' => $to] + ($tenantid === null ? [] : ['tenantid' => $tenantid]);
        $issues = $DB->get_recordset_sql($sql, $params);
        foreach ($issues as $issue) {
            yield [
                'recipient' => verifier::claims((int) $issue->id)['recipientname'] ?? '',
                'status' => standing::of_credential($issue)->status,
            ] + self::row($issue);
        }
        $issues->close();
    }

    /**
     * One credential, with name and credits as they were on the day of issue.
     *
     * @param \stdClass $issue With the ID number of the user
     * @return string[]
     */
    public static function row(\stdClass $issue): array {
        $payload = json_decode($issue->payload);
        $status = verifier::is_intact($issue) ? ledger::status($issue) : 'damaged';
        $claims = verifier::claims((int) $issue->id);
        return [
            'recipient' => $claims['recipientname'] ?? get_string('erased', 'tool_certledger'),
            'idnumber' => (string) $issue->idnumber,
            'credential' => format_string($payload->template->name ?? '', true, ['escape' => false]),
            'issuer' => format_string($payload->issuer->name ?? '', true, ['escape' => false]),
            'credits' => $payload->template->credits ?? '',
            'issued' => self::date((int) $issue->timeissued),
            'expires' => self::date((int) $issue->timeexpires),
            'status' => get_string("status:{$status}", 'tool_certledger'),
            'revoked' => self::date((int) $issue->timerevoked),
            'code' => $issue->code,
        ];
    }

    /**
     * A date in the time zone of the site, so that the list does not depend on who makes it.
     *
     * @param int $time
     * @return string Empty for 0
     */
    private static function date(int $time): string {
        return $time ? userdate($time, self::DATE, \core_date::get_server_timezone(), false) : '';
    }
}
