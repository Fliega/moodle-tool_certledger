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

namespace tool_certledger\local;

/**
 * Finds a recipient by what another system knows about them.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recipient_finder {
    /** @var string[] What a user can be found by */
    public const FIELDS = ['username', 'email', 'idnumber'];

    /**
     * Finds the one active user with this value.
     *
     * @param string $field One of FIELDS
     * @param string $value
     * @return \stdClass
     * @throws \moodle_exception If there is no such user, more than one, or the user is not active
     */
    public static function find(string $field, string $value): \stdClass {
        if (!in_array($field, self::FIELDS, true)) {
            throw new \coding_exception('Unknown field: ' . $field);
        }
        $value = trim($value);
        $users = $value === '' ? [] : self::matches($field, $value);
        if (!$users) {
            throw new \moodle_exception('error:usernotfound', 'tool_certledger');
        }
        if (count($users) > 1) {
            throw new \moodle_exception('error:userambiguous', 'tool_certledger');
        }
        $user = reset($users);
        if ($user->suspended || isguestuser($user)) {
            throw new \moodle_exception('error:userinactive', 'tool_certledger');
        }
        return $user;
    }

    /**
     * All users with a value. Upper and lower case matter only in an ID number.
     *
     * @param string $field
     * @param string $value
     * @return \stdClass[]
     */
    private static function matches(string $field, string $value): array {
        global $CFG, $DB;
        if ($field === 'username') {
            $value = \core_text::strtolower($value);
        }
        $where = 'deleted = 0 AND mnethostid = :host AND ';
        $params = ['value' => $value, 'host' => $CFG->mnet_localhost_id];
        // The plain comparison can use an index, but on some databases it ignores accents or case.
        $users = array_filter(
            $DB->get_records_select('user', "$where $field = :value", $params),
            fn(\stdClass $user): bool => $field === 'email'
                ? \core_text::strtolower($user->email) === \core_text::strtolower($value)
                : $user->$field === $value
        );
        if (!$users && $field === 'email') {
            $users = $DB->get_records_select('user', $where . $DB->sql_equal('email', ':value', false), $params);
        }
        return $users;
    }
}
