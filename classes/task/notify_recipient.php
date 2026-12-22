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

use tool_certledger\local\ledger;
use tool_certledger\local\lifecycle\renewal;

/**
 * Tells a recipient that something has happened to a credential, or is about to. Runs as the recipient, so in their language.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_recipient extends \core\task\adhoc_task {
    /** @var string[] Kinds of messages by action; people can turn off each kind */
    private const PROVIDERS = [
        'issued' => 'credentialissued',
        'revoked' => 'credentialrevoked',
        'expiring' => 'credentialexpiring',
        'grace' => 'credentialexpiring',
        'expired' => 'credentialexpiring',
        'coursesreset' => 'credentialexpiring',
    ];

    /**
     * Queues a message.
     *
     * @param \stdClass $issue At least id and userid
     * @param string $action One of the keys of PROVIDERS
     */
    public static function queue(\stdClass $issue, string $action): void {
        $task = new self();
        $task->set_userid((int) $issue->userid);
        $task->set_custom_data(['issueid' => (int) $issue->id, 'action' => $action]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Sends the message.
     */
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $issue = $DB->get_record(ledger::TABLE, ['id' => $data->issueid]);
        if (!$issue || (int) $issue->userid !== (int) $this->get_userid()) {
            // Erased in the meantime.
            return;
        }
        if ($data->action !== 'revoked' && $issue->status === 'revoked') {
            // The message on the revocation says it all.
            return;
        }
        message_send($this->message($issue, $data->action));
    }

    /**
     * Puts the message together.
     *
     * @param \stdClass $issue
     * @param string $action
     * @return \core\message\message
     */
    private function message(\stdClass $issue, string $action): \core\message\message {
        $payload = json_decode($issue->payload);
        $url = new \moodle_url('/admin/tool/certledger/my.php');
        $options = ['context' => \core\context\system::instance(), 'escape' => false];
        $a = [
            'credential' => format_string($payload->template->name, true, $options),
            'issuer' => format_string($payload->issuer->name, true, $options),
            'reason' => $issue->revocationreason
                ? get_string('reason:' . $issue->revocationreason, 'tool_certledger') : '',
            'url' => $url->out(false),
        ] + $this->dates($issue, $action);
        $text = get_string("message:{$action}", 'tool_certledger', $a);

        $message = new \core\message\message();
        $message->component = 'tool_certledger';
        $message->name = self::PROVIDERS[$action];
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = \core_user::get_user((int) $issue->userid);
        $message->subject = get_string("message:{$action}subject", 'tool_certledger', $a);
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = str_replace(
            s($a['url']),
            \html_writer::link($url, s($a['url'])),
            nl2br(s($text))
        );
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string('mycredentials', 'tool_certledger');
        return $message;
    }

    /**
     * More details for messages on expiry and renewal.
     *
     * @param \stdClass $issue
     * @param string $action
     * @return string[]
     */
    private function dates(\stdClass $issue, string $action): array {
        if (self::PROVIDERS[$action] !== 'credentialexpiring') {
            return [];
        }
        $format = get_string('strftimedate', 'langconfig');
        return [
            'expires' => userdate($issue->timeexpires, $format),
            'graceuntil' => $issue->graceuntil ? userdate($issue->graceuntil, $format) : '',
            'renewal' => $action === 'coursesreset' ? '' : renewal::hint($issue),
            'courses' => $action === 'coursesreset' ? renewal::course_names((int) $issue->templateid) : '',
        ];
    }
}
