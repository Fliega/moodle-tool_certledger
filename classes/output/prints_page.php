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
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\ledger;

/**
 * Orders for printed copies, for staff.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prints_page implements \core\output\renderable, \core\output\templatable {
    /** @var int */
    private const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param int $page Page of the list, from 0
     */
    public function __construct(
        /** @var int */
        private readonly int $page,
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
        $page = max(0, $this->page);
        $sql = "SELECT p.*, i.payload
                  FROM {" . print_orders::TABLE . "} p
                  JOIN {" . ledger::TABLE . "} i ON i.id = p.issueid
              ORDER BY p.id DESC";
        $orders = $DB->get_records_sql($sql, null, $page * self::PER_PAGE, self::PER_PAGE);
        $url = new \moodle_url('/admin/tool/certledger/prints.php');
        return [
            'orders' => array_values(array_map(self::row(...), $orders)),
            'hasorders' => (bool) $orders,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'paging' => $output->render(new \core\output\paging_bar(
                $DB->count_records(print_orders::TABLE),
                $page,
                self::PER_PAGE,
                $url
            )),
        ];
    }

    /**
     * One order.
     *
     * @param \stdClass $order
     * @return array
     */
    private static function row(\stdClass $order): array {
        $name = json_decode($order->payload)->template->name;
        return [
            'id' => (int) $order->id,
            'recipient' => $order->recipient,
            'address' => (string) $order->address,
            'name' => format_string($name, true, ['escape' => false]),
            'copies' => (int) $order->copies,
            'date' => userdate($order->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'status' => status_badge::export($order->status),
            'tracking' => (string) $order->tracking,
            'problem' => (string) $order->problem,
            'open' => print_orders::is_open($order),
        ];
    }
}
