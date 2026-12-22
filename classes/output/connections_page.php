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

namespace tool_certledger\output;

use core\output\renderer_base;
use tool_certledger\local\integration\connections;
use tool_certledger\local\integration\outbox;
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\tenant\tenants;

/**
 * List of the connections to other systems.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connections_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $tenants = tenants::menu();
        $rows = [];
        foreach ($DB->get_records(connections::TABLE, null, 'name, id') as $connection) {
            $rows[] = self::details($connection, $tenants);
        }
        return [
            'connections' => $rows,
            'hasconnections' => (bool) $rows,
            'newurl' => (new \moodle_url('/admin/tool/certledger/connection.php'))->out(false),
        ];
    }

    /**
     * One connection.
     *
     * @param \stdClass $connection
     * @param string[] $tenants Names by id
     * @return array
     */
    public static function details(\stdClass $connection, array $tenants): array {
        global $DB;
        $issuer = match (true) {
            $connection->tenantid === null => get_string('allissuers', 'tool_certledger'),
            !$connection->tenantid => get_string('siteitself', 'tool_certledger'),
            default => $tenants[$connection->tenantid] ?? '',
        };
        $params = ['id' => $connection->id];
        $queue = $connection->way === connections::PRINT ? print_orders::TABLE : outbox::TABLE;
        return [
            'name' => format_string($connection->name, true, ['escape' => false]),
            'way' => get_string("way:{$connection->way}", 'tool_certledger'),
            'url' => (string) $connection->url,
            'issuer' => html_entity_decode($issuer, ENT_QUOTES),
            'enabled' => (bool) $connection->enabled,
            'waiting' => $DB->count_records($queue, ['connectionid' => $connection->id, 'status' => 'pending']),
            'failed' => $DB->count_records($queue, ['connectionid' => $connection->id, 'status' => 'failed'])
                + ((string) $connection->lasterror !== '' ? 1 : 0),
            'editurl' => (new \moodle_url('/admin/tool/certledger/connection.php', $params))->out(false),
            'detailsurl' => (new \moodle_url('/admin/tool/certledger/deliveries.php', $params))->out(false),
        ];
    }
}
