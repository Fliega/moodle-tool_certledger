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

use tool_certledger\local\approval\requests;
use tool_certledger\local\lifecycle\renewal_fee;

/**
 * Issues credentials to people who completed all courses of a template.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_rule {
    /** @var string */
    public const TABLE = 'tool_certledger_courses';

    /**
     * Courses that have to be completed for a template.
     *
     * @param int $templateid
     * @return int[]
     */
    public static function courses(int $templateid): array {
        global $DB;
        $sql = 'SELECT courseid FROM {tool_certledger_courses} WHERE templateid = ? ORDER BY courseid';
        return array_map('intval', $DB->get_fieldset_sql($sql, [$templateid]));
    }

    /**
     * Replaces the courses of a template.
     *
     * @param int $templateid
     * @param int[] $courseids
     */
    public static function set_courses(int $templateid, array $courseids): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['templateid' => $templateid]);
        foreach (array_unique(array_filter(array_map('intval', $courseids))) as $courseid) {
            $DB->insert_record(self::TABLE, (object) ['templateid' => $templateid, 'courseid' => $courseid]);
        }
    }

    /**
     * Templates in use that need a course.
     *
     * @param int $courseid
     * @return int[]
     */
    public static function templates(int $courseid): array {
        global $DB;
        $sql = "SELECT t.id
                  FROM {tool_certledger_templates} t
                  JOIN {tool_certledger_courses} c ON c.templateid = t.id
                 WHERE c.courseid = ? AND t.archived = 0
              ORDER BY t.id";
        return array_map('intval', $DB->get_fieldset_sql($sql, [$courseid]));
    }

    /**
     * Issues the credential, or asks for approval, if the user has completed all courses and does not owe a fee for the renewal.
     *
     * @param int $templateid
     * @param int $userid
     * @return outcome|null Null if there is nothing to issue
     */
    public static function apply(int $templateid, int $userid): ?outcome {
        global $DB;
        $user = \core_user::get_user($userid);
        $archived = $DB->get_field(template_manager::TABLE, 'archived', ['id' => $templateid]);
        if (!$user || $user->deleted || $user->suspended || $archived === false || $archived) {
            return null;
        }
        $courses = self::courses($templateid);
        if (!self::is_met($templateid, $userid, $courses) || issuing::obstacle($templateid, $userid)) {
            return null;
        }
        if (renewal_fee::is_owed($templateid, $userid)) {
            return null;
        }
        return issuing::start($templateid, $userid, ['source' => 'completion', 'courses' => $courses]);
    }

    /**
     * Whether someone has completed all courses since the last credential, no matter whether anything else is in the way.
     *
     * @param int $templateid
     * @param int $userid
     * @return bool
     */
    public static function is_fulfilled(int $templateid, int $userid): bool {
        return self::is_met($templateid, $userid, self::courses($templateid));
    }

    /**
     * Whether all courses were completed after the last credential was issued or refused.
     *
     * Completions from before that have been used: otherwise a revoked or refused credential would come back.
     *
     * @param int $templateid
     * @param int $userid
     * @param int[] $courseids
     * @return bool
     */
    private static function is_met(int $templateid, int $userid, array $courseids): bool {
        global $DB;
        if (!$courseids) {
            return false;
        }
        $recipient = ['templateid' => $templateid, 'userid' => $userid];
        $last = max(
            (int) $DB->get_field(ledger::TABLE, 'MAX(timeissued)', $recipient),
            (int) $DB->get_field(requests::TABLE, 'MAX(timecreated)', $recipient + ['status' => 'rejected'])
        );
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params += ['userid' => $userid, 'last' => $last];
        $select = "userid = :userid AND course $insql AND timecompleted > :last";
        return $DB->count_records_select('course_completions', $select, $params) === count($courseids);
    }
}
