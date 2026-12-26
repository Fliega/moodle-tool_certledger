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

namespace tool_certledger\local\tenant;

use tool_certledger\event\quota_changed;
use tool_certledger\local\approval\stages;
use tool_certledger\local\chain;
use tool_certledger\local\template_manager;

/**
 * Prepaid credentials of tenants. Every change is in the chain, so the balance can be calculated again from it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quota {
    /** @var string Action in the chain */
    private const ACTION = 'quota';

    /**
     * Changes the quota of a tenant.
     *
     * @param int $tenantid
     * @param bool $limited Whether credentials are deducted from the balance at all
     * @param int $amount Credentials to add, negative to take some away
     * @param string $reference Such as the number of an invoice. It stays in the chain, so no personal details
     * @throws \moodle_exception
     */
    public static function change(int $tenantid, bool $limited, int $amount, string $reference = ''): void {
        global $DB;
        $changed = chain::exclusive(function () use ($tenantid, $limited, $amount, $reference, $DB): bool {
            $tenant = $DB->get_record(tenants::TABLE, ['id' => $tenantid], 'id, limited, balance', MUST_EXIST);
            if (!$amount && (bool) $tenant->limited === $limited) {
                return false;
            }
            $balance = (int) $tenant->balance + $amount;
            if ($balance < 0) {
                throw new \moodle_exception('error:quotanegative', 'tool_certledger', '', (int) $tenant->balance);
            }
            $DB->update_record(tenants::TABLE, (object) [
                'id' => $tenantid,
                'limited' => (int) $limited,
                'balance' => $balance,
            ]);
            chain::append(0, self::ACTION, [
                'tenant' => $tenantid,
                'limited' => (int) $limited,
                'change' => $amount,
                'reference' => $reference,
            ]);
            return true;
        });
        if ($changed) {
            quota_changed::create_from_change($tenantid, $limited, $amount)->trigger();
        }
    }

    /**
     * Deducts one credential. Only to be called inside chain::exclusive(), in the transaction that issues the credential.
     *
     * @param int $tenantid 0 for the site itself
     * @return int[] What to add to the entry of the credential; empty if nothing was deducted
     * @throws quota_exception
     */
    public static function charge(int $tenantid): array {
        global $DB;
        if (!$tenantid) {
            return [];
        }
        $tenant = $DB->get_record(tenants::TABLE, ['id' => $tenantid], 'id, limited, balance', MUST_EXIST);
        if (!$tenant->limited) {
            return [];
        }
        if ($tenant->balance < 1) {
            throw new quota_exception();
        }
        $DB->set_field(tenants::TABLE, 'balance', $tenant->balance - 1, ['id' => $tenantid]);
        return ['charged' => $tenantid];
    }

    /**
     * How many credentials can still be issued at once from a template.
     *
     * @param int $templateid
     * @return int|null Null if there is no limit, or if approval comes first: then the last approval is what counts
     */
    public static function left(int $templateid): ?int {
        global $DB;
        $sql = "SELECT n.balance
                  FROM {" . tenants::TABLE . "} n
                  JOIN {" . template_manager::TABLE . "} t ON t.tenantid = n.id
                 WHERE t.id = ? AND n.limited = 1";
        $balance = $DB->get_field_sql($sql, [$templateid]);
        return $balance === false || stages::roles($templateid) ? null : (int) $balance;
    }

    /**
     * The latest changes of the quota of a tenant.
     *
     * @param int $tenantid
     * @param int $limit
     * @return \stdClass[] Entries of the chain with decoded details, the latest first
     */
    public static function history(int $tenantid, int $limit): array {
        global $DB;
        $select = 'issueid = 0 AND action = :action AND ' . $DB->sql_like('details', ':tenant');
        // The details are in canonical JSON with sorted keys, so the tenant is always at the end.
        $params = ['action' => self::ACTION, 'tenant' => '%"tenant":' . $tenantid . '}'];
        $entries = $DB->get_records_select(chain::TABLE, $select, $params, 'seq DESC', '*', 0, $limit);
        foreach ($entries as $entry) {
            $entry->details = json_decode($entry->details);
        }
        return array_values($entries);
    }

    /**
     * Compares the balances with the chain.
     *
     * @return string[] One line per problem
     */
    public static function check(): array {
        global $DB;
        $limited = [];
        $balance = [];
        $changes = $DB->get_recordset_select(chain::TABLE, 'issueid = 0 AND action = ?', [self::ACTION], 'seq');
        foreach ($changes as $entry) {
            $details = json_decode($entry->details, true);
            $limited[$details['tenant']] = $details['limited'];
            $balance[$details['tenant']] = ($balance[$details['tenant']] ?? 0) + $details['change'];
        }
        $changes->close();

        $select = "action = 'issued' AND " . $DB->sql_like('details', '?');
        $issued = $DB->get_recordset_select(chain::TABLE, $select, ['%"charged":%'], 'seq', 'id, details');
        foreach ($issued as $entry) {
            $tenantid = json_decode($entry->details, true)['charged'];
            $balance[$tenantid] = ($balance[$tenantid] ?? 0) - 1;
        }
        $issued->close();

        $problems = [];
        $tenants = $DB->get_records(tenants::TABLE, null, 'id', 'id, limited, balance');
        foreach ($tenants as $id => $tenant) {
            if ((int) $tenant->limited !== ($limited[$id] ?? 0) || (int) $tenant->balance !== ($balance[$id] ?? 0)) {
                $problems[] = get_string('ledgerproblem:quota', 'tool_certledger', $id);
            }
        }
        foreach (array_keys(array_diff_key($balance, $tenants)) as $id) {
            $problems[] = get_string('ledgerproblem:tenantgone', 'tool_certledger', $id);
        }
        return $problems;
    }
}
