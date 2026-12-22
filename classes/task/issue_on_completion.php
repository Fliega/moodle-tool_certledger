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
use tool_certledger\local\tenant\quota_exception;

/**
 * Issues a credential after a course was completed.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_on_completion extends \core\task\adhoc_task {
    /** @var int Seconds until the next attempt if the quota of the tenant is used up */
    public const QUOTA_DELAY = HOURSECS;

    /**
     * Issues the credential if all courses are completed.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        try {
            $outcome = completion_rule::apply((int) $data->templateid, (int) $data->userid);
        } catch (quota_exception) {
            // Moodle gives up on a task that fails too often, but the learner has earned the credential.
            $task = new self();
            $task->set_custom_data($data);
            $task->set_next_run_time(\core\di::get(\core\clock::class)->time() + self::QUOTA_DELAY);
            \core\task\manager::queue_adhoc_task($task);
            mtrace('The quota of the tenant is used up. Trying again later');
            return;
        }
        mtrace(match (true) {
            (bool) $outcome?->issue => "Issued credential {$outcome->issue->id}",
            (bool) $outcome?->request => "Request {$outcome->request->id} waits for approval",
            default => 'Nothing to issue',
        });
    }
}
