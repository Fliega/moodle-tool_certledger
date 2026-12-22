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

use tool_certledger\local\approval\approvers;
use tool_certledger\local\vault;

/**
 * Tells people once a day how much waits for them. One message each, however many credentials there are.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remind_approvers extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:remind_approvers', 'tool_certledger');
    }

    /**
     * Sends the messages.
     */
    public function execute(): void {
        $sent = 0;
        foreach ($this->people() as $userid) {
            $user = \core_user::get_user($userid);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $lines = array_filter([
                $this->line($user, 'approvals', approvers::count_waiting($userid)),
                $this->line($user, 'vault', $this->reviewable($userid)),
            ]);
            if ($lines) {
                message_send($this->message($user, implode("\n\n", $lines)));
                $sent++;
            }
        }
        mtrace("Messages sent: {$sent}");
    }

    /**
     * Everybody who may have something to do.
     *
     * @return int[]
     */
    private function people(): array {
        $reviewers = get_users_by_capability(\core\context\system::instance(), 'tool/certledger:reviewexternal', 'u.id');
        return array_map('intval', array_unique([...approvers::candidates(), ...array_keys($reviewers)]));
    }

    /**
     * How many external credentials someone can review.
     *
     * @param int $userid
     * @return int
     */
    private function reviewable(int $userid): int {
        $able = has_capability('tool/certledger:reviewexternal', \core\context\system::instance(), $userid);
        return $able ? vault::count_reviewable($userid) : 0;
    }

    /**
     * One line of the message, in the language of the reader.
     *
     * @param \stdClass $user
     * @param string $page approvals or vault
     * @param int $count
     * @return string|null Null if nothing waits
     */
    private function line(\stdClass $user, string $page, int $count): ?string {
        $url = new \moodle_url("/admin/tool/certledger/{$page}.php");
        return $count ? $this->text($user, "message:{$page}", ['count' => $count, 'url' => $url->out(false)]) : null;
    }

    /**
     * A text in the language of the reader.
     *
     * @param \stdClass $user
     * @param string $identifier
     * @param array|null $a
     * @return string
     */
    private function text(\stdClass $user, string $identifier, ?array $a = null): string {
        return get_string_manager()->get_string($identifier, 'tool_certledger', $a, $user->lang);
    }

    /**
     * Puts the message together.
     *
     * @param \stdClass $user
     * @param string $text
     * @return \core\message\message
     */
    private function message(\stdClass $user, string $text): \core\message\message {
        $message = new \core\message\message();
        $message->component = 'tool_certledger';
        $message->name = 'approvalneeded';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $this->text($user, 'message:waitingsubject');
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false);
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        return $message;
    }
}
