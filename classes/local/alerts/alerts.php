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
 * What staff should look at. An alert stays open until someone closes it or its cause is gone.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class alerts {
    /** @var string */
    public const TABLE = 'tool_certledger_alerts';

    /**
     * Opens an alert, unless there is already an open one on the same subject. That one gets the new details.
     *
     * @param string $kind Has a text "alert:kind"
     * @param string $subject What it is about, for example the id of a tenant
     * @param array $details Values for the text. No personal details
     * @param int $userid The person it is about, 0 for none
     * @return \stdClass|null The new alert, null if it was open before
     */
    public static function raise(string $kind, string $subject, array $details, int $userid = 0): ?\stdClass {
        global $DB;
        $alert = (object) [
            'kind' => $kind,
            'subject' => $subject,
            'userid' => $userid,
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
        $open = ['kind' => $kind, 'subject' => $subject, 'timeclosed' => 0];
        if ($id = $DB->get_field(self::TABLE, 'MAX(id)', $open)) {
            $DB->set_field(self::TABLE, 'details', $alert->details, ['id' => $id]);
            return null;
        }
        $alert->timecreated = \core\di::get(\core\clock::class)->time();
        $alert->timeclosed = 0;
        $alert->closedby = 0;
        $alert->id = $DB->insert_record(self::TABLE, $alert);
        return $alert;
    }

    /**
     * Closes the alerts whose cause is gone.
     *
     * @param string $kind
     * @param string[] $subjects Those that still have the problem
     */
    public static function settle(string $kind, array $subjects = []): void {
        global $DB;
        foreach ($DB->get_records(self::TABLE, ['kind' => $kind, 'timeclosed' => 0], 'id', 'id, subject') as $alert) {
            if (!in_array($alert->subject, $subjects, true)) {
                self::end((int) $alert->id, 0);
            }
        }
    }

    /**
     * Closes an alert that someone has looked at.
     *
     * @param int $id
     * @throws \moodle_exception If it is about the same person
     */
    public static function close(int $id): void {
        global $DB, $USER;
        $alert = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (!self::can_close($alert)) {
            throw new \moodle_exception('error:ownalert', 'tool_certledger');
        }
        if (!$alert->timeclosed) {
            self::end($id, (int) $USER->id);
        }
    }

    /**
     * Whether the person who is logged in may close an alert. Nobody can close one about themselves.
     *
     * @param \stdClass $alert
     * @return bool
     */
    public static function can_close(\stdClass $alert): bool {
        global $USER;
        return (int) $alert->userid !== (int) $USER->id;
    }

    /**
     * Text of an alert.
     *
     * @param \stdClass $alert
     * @param string|null $lang Null for the current language
     * @return string Plain text
     */
    public static function text(\stdClass $alert, ?string $lang = null): string {
        $values = json_decode($alert->details, true);
        $strings = get_string_manager();
        if (isset($values['until'])) {
            $format = $strings->get_string('strftimedate', 'langconfig', null, $lang);
            $values['until'] = userdate((int) $values['until'], $format);
        }
        $person = $alert->userid ? \core_user::get_user((int) $alert->userid) : false;
        $values['person'] = $person ? fullname($person, true) : $strings->get_string('unknownuser', 'core', null, $lang);
        return $strings->get_string("alert:{$alert->kind}", 'tool_certledger', $values, $lang);
    }

    /**
     * Closes an alert.
     *
     * @param int $id
     * @param int $userid 0 if the cause is gone
     */
    private static function end(int $id, int $userid): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'timeclosed' => \core\di::get(\core\clock::class)->time(),
            'closedby' => $userid,
        ]);
    }
}
