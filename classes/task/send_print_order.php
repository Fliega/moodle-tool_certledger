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

namespace tool_certledger\task;

use tool_certledger\local\integration\print_orders;

/**
 * Sends an order to a print service. If that fails, Moodle tries it again with growing intervals.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_print_order extends \core\task\adhoc_task {
    /**
     * Queues an order, unless it is already queued.
     *
     * @param int $orderid
     */
    public static function queue(int $orderid): void {
        $task = new self();
        $task->set_custom_data(['orderid' => $orderid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Sends the order.
     */
    public function execute(): void {
        $orderid = (int) $this->get_custom_data()->orderid;
        mtrace("Print order {$orderid}: " . print_orders::send($orderid));
    }
}
