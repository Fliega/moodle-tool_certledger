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

namespace tool_certledger;

use tool_certledger\local\completion_rule;
use tool_certledger\task\create_document;
use tool_certledger\task\issue_on_completion;
use tool_certledger\task\notify_holder;
use tool_certledger\task\notify_recipient;

/**
 * Reacts to events.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Queues the check of all templates that need the course. The work is done by cron, where it is tried again if it fails.
     *
     * @param \core\event\course_completed $event
     */
    public static function course_completed(\core\event\course_completed $event): void {
        foreach (completion_rule::templates((int) $event->courseid) as $templateid) {
            $task = new issue_on_completion();
            $task->set_custom_data(['templateid' => $templateid, 'userid' => (int) $event->relateduserid]);
            \core\task\manager::queue_adhoc_task($task);
        }
    }

    /**
     * Queues the document and the message to the recipient.
     *
     * @param event\credential_issued|event\credential_revoked $event
     */
    public static function credential_changed(event\credential_issued|event\credential_revoked $event): void {
        if (!$event->relateduserid) {
            return;
        }
        if ($event instanceof event\credential_issued) {
            $document = new create_document();
            $document->set_custom_data(['issueid' => (int) $event->objectid]);
            \core\task\manager::queue_adhoc_task($document);
        }
        $task = new notify_recipient();
        $task->set_userid((int) $event->relateduserid);
        $task->set_custom_data([
            'issueid' => (int) $event->objectid,
            'action' => $event instanceof event\credential_issued ? 'issued' : 'revoked',
        ]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Queues the message on the review of an external credential.
     *
     * @param event\external_reviewed $event
     */
    public static function external_reviewed(event\external_reviewed $event): void {
        $task = new notify_holder();
        $task->set_userid((int) $event->relateduserid);
        $task->set_custom_data(['id' => (int) $event->objectid]);
        \core\task\manager::queue_adhoc_task($task);
    }
}
