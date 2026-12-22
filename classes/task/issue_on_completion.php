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

use tool_certledger\local\completion_rule;

/**
 * Issues a credential after a course was completed.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_on_completion extends \core\task\adhoc_task {
    /**
     * Issues the credential if all courses are completed.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $outcome = completion_rule::apply((int) $data->templateid, (int) $data->userid);
        mtrace(match (true) {
            (bool) $outcome?->issue => "Issued credential {$outcome->issue->id}",
            (bool) $outcome?->request => "Request {$outcome->request->id} waits for approval",
            default => 'Nothing to issue',
        });
    }
}
