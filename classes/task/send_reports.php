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

use tool_certledger\local\integration\registry;

/**
 * Sends lists of new and changed credentials to regulators.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_reports extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:send_reports', 'tool_certledger');
    }

    /**
     * Sends the lists. If one of them fails, the task fails, so that it is tried again soon.
     *
     * @throws \moodle_exception
     */
    public function execute(): void {
        $result = registry::send_all();
        foreach ($result as $name => $count) {
            mtrace("Connection {$name}: " . ($count < 0 ? 'failed' : "{$count} credentials"));
        }
        if (in_array(-1, $result, true)) {
            throw new \moodle_exception('error:reports', 'tool_certledger');
        }
    }
}
