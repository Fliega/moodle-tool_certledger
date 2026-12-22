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

use tool_certledger\local\ledger;

/**
 * Credits of learners by year. They count in the year of issue, also after expiry, but not after a revocation.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class account {
    /** @var string Credentials that count */
    private const COUNTS = "status = 'active' AND credits > 0 AND userid > 0";

    /**
     * Credits of one learner.
     *
     * @param int $userid
     * @return float[] By label of the year, the latest first
     */
    public static function of_user(int $userid): array {
        global $DB;
        $select = self::COUNTS . ' AND userid = ?';
        $years = [];
        $issues = $DB->get_records_select(ledger::TABLE, $select, [$userid], 'timeissued DESC', 'id, timeissued, credits');
        foreach ($issues as $issue) {
            $label = credit_year::of((int) $issue->timeissued)->label();
            $years[$label] = ($years[$label] ?? 0.0) + (float) $issue->credits;
        }
        return $years;
    }

    /**
     * Number of learners with credits in a year.
     *
     * @param credit_year $year
     * @param int $templateid 0 for all
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return int
     */
    public static function count_users(credit_year $year, int $templateid = 0, ?int $tenantid = null): int {
        global $DB;
        [$select, $params] = self::filter($year, $templateid, $tenantid);
        return $DB->count_records_select(ledger::TABLE, $select, $params, 'COUNT(DISTINCT userid)');
    }

    /**
     * Learners with their credits in a year, by name.
     *
     * @param credit_year $year
     * @param int $templateid 0 for all
     * @param int $from
     * @param int $limit
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return \stdClass[] Name fields of the user, credits and amount (number of credentials)
     */
    public static function users(credit_year $year, int $templateid, int $from, int $limit, ?int $tenantid = null): array {
        global $DB;
        [$select, $params] = self::filter($year, $templateid, $tenantid);
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT u.id{$names}, a.credits, a.amount
                  FROM (SELECT userid, SUM(credits) AS credits, COUNT(id) AS amount
                          FROM {tool_certledger_issues}
                         WHERE {$select}
                      GROUP BY userid) a
                  JOIN {user} u ON u.id = a.userid
              ORDER BY u.lastname, u.firstname, u.id";
        return $DB->get_records_sql($sql, $params, $from, $limit);
    }

    /**
     * Years in which credentials were issued.
     *
     * @return string[] Labels by calendar year, the latest first; at least the current year
     */
    public static function years(): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $first = (int) $DB->get_field_sql('SELECT MIN(timeissued) FROM {tool_certledger_issues}') ?: $now;
        $years = [];
        foreach (range(credit_year::of($now)->year, credit_year::of(min($first, $now))->year) as $year) {
            $years[$year] = (new credit_year($year))->label();
        }
        return $years;
    }

    /**
     * Condition for the credentials that count in a year.
     *
     * @param credit_year $year
     * @param int $templateid
     * @param int|null $tenantid
     * @return array
     */
    private static function filter(credit_year $year, int $templateid, ?int $tenantid): array {
        $select = self::COUNTS . ' AND timeissued >= :start AND timeissued < :end';
        $params = ['start' => $year->start(), 'end' => $year->end()];
        if ($templateid) {
            $select .= ' AND templateid = :templateid';
            $params['templateid'] = $templateid;
        }
        if ($tenantid !== null) {
            $select .= ' AND tenantid = :tenantid';
            $params['tenantid'] = $tenantid;
        }
        return [$select, $params];
    }
}
