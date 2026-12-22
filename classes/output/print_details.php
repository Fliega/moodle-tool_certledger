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

use tool_certledger\local\integration\print_orders;

/**
 * Printed copies of a credential, for its holder.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class print_details {
    /**
     * Orders for a credential that were not cancelled.
     *
     * @param int $issueid
     * @return array[]
     */
    public static function of_credential(int $issueid): array {
        global $DB;
        $orders = $DB->get_records_select(print_orders::TABLE, "issueid = ? AND status <> 'cancelled'", [$issueid], 'id DESC');
        return array_values(array_map(fn(\stdClass $order): array => [
            'date' => userdate($order->timecreated, get_string('strftimedate', 'langconfig')),
            'status' => status_badge::export($order->status),
            'tracking' => (string) $order->tracking,
        ], $orders));
    }
}
