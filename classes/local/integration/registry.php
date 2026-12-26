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

use tool_certledger\event\report_sent;
use tool_certledger\local\chain;
use tool_certledger\local\credits\report;
use tool_certledger\local\program;

/**
 * Sends lists of new and changed credentials to regulators and professional bodies.
 *
 * A connection remembers the last entry of the ledger that was sent. If something fails, the same entries are part of the next
 * file.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** @var int Seconds to wait for the other side */
    private const TIMEOUT = 300;

    /**
     * Sends a file to every connection for which something has changed.
     *
     * @return int[] Number of credentials by name of the connection, -1 if it failed
     */
    public static function send_all(): array {
        global $DB;
        $result = [];
        $select = 'way IN (:upload, :program) AND enabled = 1';
        $params = ['upload' => connections::UPLOAD, 'program' => connections::PROGRAM];
        $records = $DB->get_records_select(connections::TABLE, $select, $params, 'id');
        foreach ($records as $connection) {
            $label = "{$connection->id} ({$connection->name})";
            try {
                $result[$label] = self::send($connection);
            } catch (delivery_exception $e) {
                $DB->set_field(connections::TABLE, 'lasterror', $e->reason, ['id' => $connection->id]);
                $result[$label] = -1;
            }
        }
        return $result;
    }

    /**
     * Sends a file with the changes since the last one.
     *
     * @param \stdClass $connection
     * @return int Number of credentials; without any, nothing is sent
     * @throws delivery_exception
     */
    public static function send(\stdClass $connection): int {
        global $DB;
        $from = (int) $connection->lastentry;
        $to = (int) (chain::head()->seq ?? 0);
        $tenantid = $connection->tenantid === null ? null : (int) $connection->tenantid;
        $rows = $to > $from ? iterator_to_array(report::changes($from, $to, $tenantid), false) : [];
        if ($rows) {
            $name = "credentials-{$connection->id}-" . ($from + 1) . "-{$to}";
            $path = \core\dataformat::write_data($name, 'csv', array_keys($rows[0]), $rows);
            self::hand_over($connection, "{$name}.csv", (string) file_get_contents($path));
        }
        $update = ['id' => $connection->id, 'lastentry' => $to, 'lasterror' => null];
        if ($rows) {
            $update['timesent'] = \core\di::get(\core\clock::class)->time();
        }
        $DB->update_record(connections::TABLE, (object) $update);
        if ($rows) {
            report_sent::create_from_file((int) $connection->id, $from + 1, $to, count($rows))->trigger();
        }
        return count($rows);
    }

    /**
     * Gives the file to the other system.
     *
     * @param \stdClass $connection
     * @param string $name
     * @param string $content
     * @throws delivery_exception
     */
    private static function hand_over(\stdClass $connection, string $name, string $content): void {
        if ($connection->way === connections::UPLOAD) {
            $headers = ['Content-Disposition' => "attachment; filename=\"{$name}\""];
            transport::post($connection, basename($name, '.csv'), $content, 'text/csv; charset=utf-8', self::TIMEOUT, $headers);
            return;
        }
        $path = (string) get_config('tool_certledger', 'exportcommand');
        if (!is_file($path) || !is_executable($path)) {
            throw new delivery_exception(get_string('problem:notexecutable', 'tool_certledger', $path));
        }
        try {
            program::run([$path, (string) $connection->id, $name], make_request_directory(), self::TIMEOUT, $content);
        } catch (\RuntimeException $e) {
            throw new delivery_exception($e->getMessage());
        }
    }
}
