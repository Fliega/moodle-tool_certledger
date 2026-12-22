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

use tool_certledger\local\vault;

/**
 * Tells someone the result of the review of an external credential. Runs as this person, so in their language.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_holder extends \core\task\adhoc_task {
    /**
     * Sends the message.
     */
    public function execute(): void {
        global $DB;
        $record = $DB->get_record(vault::TABLE, ['id' => $this->get_custom_data()->id]);
        if (!$record || $record->status === 'pending') {
            // Deleted in the meantime.
            return;
        }
        $url = new \moodle_url('/admin/tool/certledger/my.php');
        $a = ['credential' => $record->name, 'message' => (string) $record->message, 'url' => $url->out(false)];
        $text = get_string("message:external{$record->status}", 'tool_certledger', $a);

        $message = new \core\message\message();
        $message->component = 'tool_certledger';
        $message->name = 'externalreviewed';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = \core_user::get_user((int) $record->userid);
        $message->subject = get_string("message:external{$record->status}subject", 'tool_certledger', $a);
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false);
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string('mycredentials', 'tool_certledger');
        message_send($message);
    }
}
