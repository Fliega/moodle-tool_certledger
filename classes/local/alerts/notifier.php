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

namespace tool_certledger\local\alerts;

/**
 * Tells staff about new alerts.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /**
     * Sends one message with all new alerts to each person who may see them, but nobody gets those about themselves.
     *
     * @param \stdClass[] $alerts
     * @return int Number of messages
     */
    public static function send(array $alerts): int {
        $sent = 0;
        foreach ($alerts ? self::people() : [] as $user) {
            $lines = [];
            foreach ($alerts as $alert) {
                if ((int) $alert->userid !== (int) $user->id) {
                    $lines[] = alerts::text($alert, $user->lang);
                }
            }
            if ($lines) {
                message_send(self::message($user, $lines));
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Everybody who may see alerts. Administrators have no role that says so.
     *
     * @return \stdClass[] By id
     */
    private static function people(): array {
        $people = get_users_by_capability(\core\context\system::instance(), 'tool/certledger:viewalerts') + get_admins();
        return array_filter($people, fn(\stdClass $user): bool => !$user->deleted && !$user->suspended);
    }

    /**
     * Puts the message together.
     *
     * @param \stdClass $user
     * @param string[] $lines
     * @return \core\message\message
     */
    private static function message(\stdClass $user, array $lines): \core\message\message {
        $url = new \moodle_url('/admin/tool/certledger/alerts.php');
        $text = implode("\n\n", [...$lines, $url->out(false)]);
        $message = new \core\message\message();
        $message->component = 'tool_certledger';
        $message->name = 'alert';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string_manager()->get_string('message:alertsubject', 'tool_certledger', null, $user->lang);
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false);
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string_manager()->get_string('alerts', 'tool_certledger', null, $user->lang);
        return $message;
    }
}
