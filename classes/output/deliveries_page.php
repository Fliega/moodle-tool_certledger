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
use tool_certledger\local\tenant\tenants;

/**
 * State of a connection to another system.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deliveries_page implements \core\output\renderable, \core\output\templatable {
    /** @var int Messages on the page */
    private const LIMIT = 50;

    /**
     * Constructor.
     *
     * @param \stdClass $connection
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $connection,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $connection = $this->connection;
        $iswebhook = $connection->way === connections::WEBHOOK;
        $conditions = ['connectionid' => $connection->id];
        $deliveries = $DB->get_records(outbox::TABLE, $conditions, 'id DESC', '*', 0, self::LIMIT);
        return connections_page::details($connection, tenants::menu()) + [
            'id' => (int) $connection->id,
            'actionurl' => (new \moodle_url('/admin/tool/certledger/deliveries.php'))->out(false),
            'listurl' => (new \moodle_url('/admin/tool/certledger/connections.php'))->out(false),
            'sesskey' => sesskey(),
            'iswebhook' => $iswebhook,
            'cantest' => $iswebhook || $connection->way === connections::PRINT,
            'printsurl' => $connection->way === connections::PRINT
                ? (new \moodle_url('/admin/tool/certledger/prints.php'))->out(false) : null,
            'hassecret' => $connection->way !== connections::PROGRAM,
            'timesent' => self::date((int) $connection->timesent),
            'problem' => (string) $connection->lasterror,
            'deliveries' => array_values(array_map(self::row(...), $deliveries)),
            'hasdeliveries' => (bool) $deliveries,
        ];
    }

    /**
     * One message.
     *
     * @param \stdClass $delivery
     * @return array
     */
    private static function row(\stdClass $delivery): array {
        return [
            'issueid' => (int) $delivery->issueid,
            'action' => get_string("delivery:{$delivery->action}", 'tool_certledger'),
            'created' => self::date((int) $delivery->timecreated),
            'status' => status_badge::export($delivery->status),
            'attempts' => (int) $delivery->attempts,
            'next' => $delivery->status === 'pending' && $delivery->attempts ? self::date((int) $delivery->nextattempt) : null,
            'problem' => (string) $delivery->lasterror,
        ];
    }

    /**
     * A point in time.
     *
     * @param int $time
     * @return string|null Null for 0
     */
    private static function date(int $time): ?string {
        return $time ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : null;
    }
}
