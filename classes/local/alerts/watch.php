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

namespace tool_certledger\local\alerts;

use tool_certledger\local\anchors;
use tool_certledger\local\chain;
use tool_certledger\local\integration\connections;
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\pades\certificate;
use tool_certledger\local\pades\signature_exception;
use tool_certledger\local\pades\signer;
use tool_certledger\local\tenant\tenants;
use tool_certledger\local\verifier;
use tool_certledger\local\wallet\apple_certificate;
use tool_certledger\local\wallet\wallet_exception;

/**
 * Looks for things that staff should know.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class watch {
    /** @var string[] Actions in the ledger of which nobody should do many in a short time */
    private const ACTIONS = ['issued', 'revoked'];

    /**
     * Quick checks, to be done often.
     *
     * @return \stdClass[] New alerts
     */
    public static function run(): array {
        return array_values(array_filter([
            ...self::volume(),
            ...self::quotas(),
            ...self::certificates(),
            ...self::connections(),
            self::refunds(),
        ]));
    }

    /**
     * Checks the whole ledger and gets a time stamp for its last entry. This can take a while.
     *
     * @return \stdClass[] New alerts
     */
    public static function check_ledger(): array {
        $problems = verifier::check_ledger();
        $new = [self::state('ledger', $problems ? ['ledger' => [
            'count' => count($problems),
            'first' => $problems[0],
        ]] : [])];
        $failure = [];
        // A time stamp would only confirm the damage.
        if (!$problems && anchors::is_enabled()) {
            try {
                anchors::create();
            } catch (signature_exception $e) {
                $failure = ['anchor' => ['problem' => $e->debuginfo]];
            }
        }
        $new[] = self::state('anchor', $failure);
        set_config('ledgerchecked', \core\di::get(\core\clock::class)->time(), 'tool_certledger');
        return array_merge(...$new);
    }

    /**
     * People who issued or revoked unusually many credentials within an hour. What the site does by itself has no actor.
     *
     * @return \stdClass[]
     */
    private static function volume(): array {
        global $DB;
        $last = (int) (chain::head()->seq ?? 0);
        $checked = get_config('tool_certledger', 'volumechecked');
        set_config('volumechecked', $last, 'tool_certledger');
        $limit = (int) get_config('tool_certledger', 'alertvolume');
        // The first time, there is no reason to look at old entries.
        if (!$limit || $checked === false || $last <= (int) $checked) {
            return [];
        }
        $first = (int) $DB->get_field_select(chain::TABLE, 'MIN(timecreated)', 'seq > ?', [$checked]);
        [$insql, $params] = $DB->get_in_or_equal(self::ACTIONS, SQL_PARAMS_NAMED);
        $select = "actorid > 0 AND timecreated > :start AND action {$insql}";
        // An hour can have begun before the last check. Without its first part, somebody who spreads the work over two checks
        // would never reach the limit.
        $params['start'] = $first - HOURSECS;
        $entries = $DB->get_recordset_select(chain::TABLE, $select, $params, 'timecreated, seq');
        $times = [];
        foreach ($entries as $entry) {
            $times[$entry->action][(int) $entry->actorid][(int) $entry->seq] = (int) $entry->timecreated;
        }
        $entries->close();

        $new = [];
        foreach ($times as $action => $people) {
            foreach ($people as $userid => $list) {
                $count = self::most_in_an_hour($list, (int) $checked);
                if ($count > $limit) {
                    $new[] = alerts::raise($action, (string) $userid, ['count' => $count], $userid);
                }
            }
        }
        return $new;
    }

    /**
     * The highest number of actions within an hour. Hours that ended before the last check were looked at then.
     *
     * @param int[] $times Sorted, by position in the ledger
     * @param int $checked Last position that was looked at before
     * @return int
     */
    private static function most_in_an_hour(array $times, int $checked): int {
        $most = 0;
        $hour = [];
        foreach ($times as $seq => $time) {
            $hour[] = $time;
            while ($hour[0] <= $time - HOURSECS) {
                array_shift($hour);
            }
            if ($seq > $checked) {
                $most = max($most, count($hour));
            }
        }
        return $most;
    }

    /**
     * Tenants that have few prepaid credentials left.
     *
     * @return \stdClass[]
     */
    private static function quotas(): array {
        global $DB;
        $limit = (int) get_config('tool_certledger', 'alertquota');
        $tenants = $limit
            ? $DB->get_records_select(tenants::TABLE, 'limited = 1 AND balance < ?', [$limit], 'id', 'id, name, balance') : [];
        return self::state('quota', array_map(
            fn(\stdClass $tenant): array => ['tenant' => $tenant->name, 'left' => (int) $tenant->balance],
            $tenants
        ));
    }

    /**
     * Certificates that expire soon or do not work.
     *
     * @return \stdClass[]
     */
    private static function certificates(): array {
        $sources = [
            'pdf' => fn(): ?certificate => signer::selected()?->certificate,
            'apple' => fn(): ?certificate => apple_certificate::is_enabled()
                ? apple_certificate::from_settings()->certificate : null,
        ];
        $now = \core\di::get(\core\clock::class)->time();
        $expiring = $broken = [];
        foreach ($sources as $subject => $source) {
            try {
                $certificate = $source();
                if ($certificate && !$certificate->is_valid_at($now + certificate::WARNING_TIME)) {
                    $expiring[$subject] = ['name' => $certificate->name(), 'until' => $certificate->valid_until()];
                }
            } catch (signature_exception | wallet_exception $e) {
                $broken[$subject] = ['problem' => (string) $e->debuginfo];
            }
        }
        return [...self::state('certificate', $expiring), ...self::state('certificatebroken', $broken)];
    }

    /**
     * Connections to other systems that do not work.
     *
     * @return \stdClass[]
     */
    private static function connections(): array {
        global $DB;
        $sql = "SELECT c.id, c.name
                  FROM {" . connections::TABLE . "} c
                 WHERE c.enabled = 1
                       AND (c.lasterror IS NOT NULL
                            OR EXISTS (SELECT 1 FROM {tool_certledger_deliveries} d
                                        WHERE d.connectionid = c.id AND d.status = 'failed')
                            OR EXISTS (SELECT 1 FROM {" . print_orders::TABLE . "} p
                                        WHERE p.connectionid = c.id AND p.status = 'failed'))
              ORDER BY c.id";
        return self::state('connection', array_map(
            fn(\stdClass $connection): array => ['name' => $connection->name],
            $DB->get_records_sql($sql)
        ));
    }

    /**
     * Payments that have to be returned.
     *
     * @return \stdClass|null
     */
    private static function refunds(): ?\stdClass {
        global $DB;
        $count = $DB->count_records(renewal_fee::TABLE, ['status' => 'surplus']);
        return self::state('refund', $count ? ['refund' => ['count' => $count]] : [])[0] ?? null;
    }

    /**
     * Opens alerts for all problems of a kind and closes those that are solved.
     *
     * @param string $kind
     * @param array[] $problems Details by subject
     * @return \stdClass[] New alerts
     */
    private static function state(string $kind, array $problems): array {
        alerts::settle($kind, array_map('strval', array_keys($problems)));
        $new = [];
        foreach ($problems as $subject => $details) {
            $new[] = alerts::raise($kind, (string) $subject, $details);
        }
        return array_values(array_filter($new));
    }
}
