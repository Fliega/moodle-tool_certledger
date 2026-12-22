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
use tool_certledger\local\lifecycle\hold;
use tool_certledger\local\lifecycle\notices;
use tool_certledger\local\lifecycle\renewal;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\oid4vci\offers;

/**
 * Looks once a day for credentials that expire or can be renewed. The status itself does not depend on this task.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_lifecycle extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:process_lifecycle', 'tool_certledger');
    }

    /**
     * Queues messages and renewals.
     */
    public function execute(): void {
        mtrace('Messages queued: ' . notices::send());
        mtrace('Paid renewals: ' . renewal_fee::retry());
        mtrace('Renewals queued: ' . renewal::queue());
        mtrace('Erased after a legal hold: ' . hold::erase_released());
        offers::clean();
        print_orders::clean();
    }
}
