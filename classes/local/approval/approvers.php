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

namespace tool_certledger\local\approval;

use tool_certledger\local\completion_rule;

/**
 * Finds out who may decide on which request.
 *
 * An approver holds the role of the stage, either for the whole site or in a course of the template (also through its category).
 * Nobody decides on their own credential, on one they asked for, or at two stages of the same request.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class approvers {
    /**
     * Whether someone may decide on a request now.
     *
     * @param \stdClass $request
     * @param progress $progress
     * @param int $userid
     * @return bool
     */
    public static function can_sign(\stdClass $request, progress $progress, int $userid): bool {
        global $DB;
        $role = $progress->role();
        if (!$role || !$userid || in_array($userid, [(int) $request->userid, (int) $request->requesterid], true)) {
            return false;
        }
        $signed = ['requestid' => $request->id, 'version' => $progress->version, 'userid' => $userid];
        return !$DB->record_exists(requests::SIGNOFFS, $signed) && self::holds((int) $request->templateid, $role, $userid);
    }

    /**
     * Whether someone may see a request.
     *
     * @param \stdClass $request
     * @param int $userid
     * @return bool
     */
    public static function can_view(\stdClass $request, int $userid): bool {
        global $DB;
        return has_capability('tool/certledger:viewledger', \core\context\system::instance(), $userid)
            || $DB->record_exists(requests::SIGNOFFS, ['requestid' => $request->id, 'userid' => $userid])
            || self::can_sign($request, progress::of($request), $userid);
    }

    /**
     * Whether someone has a role that is named in any stage. A quick check for menus.
     *
     * @param int $userid
     * @return bool
     */
    public static function is_candidate(int $userid): bool {
        global $DB;
        $sql = "SELECT 1
                  FROM {role_assignments} a
                  JOIN {tool_certledger_stages} s ON s.roleid = a.roleid
                 WHERE a.userid = ?";
        return $DB->record_exists_sql($sql, [$userid]);
    }

    /**
     * How many requests wait for a decision of someone.
     *
     * @param int $userid
     * @return int
     */
    public static function count_waiting(int $userid): int {
        global $DB;
        [$from, $params] = self::waiting_sql($userid);
        return $from ? $DB->count_records_sql("SELECT COUNT(1) $from", $params) : 0;
    }

    /**
     * Requests that wait for a decision of someone, oldest first.
     *
     * @param int $userid
     * @param int $offset
     * @param int $limit
     * @return \stdClass[]
     */
    public static function waiting(int $userid, int $offset, int $limit): array {
        global $DB;
        [$from, $params] = self::waiting_sql($userid);
        return $from ? $DB->get_records_sql("SELECT r.* $from ORDER BY r.id", $params, $offset, $limit) : [];
    }

    /**
     * People who hold the role of a stage in which something may be waiting.
     *
     * @return int[] User ids; whether anything waits for them is not checked
     */
    public static function candidates(): array {
        global $DB;
        $userids = [];
        foreach (self::open_templates() as $templateid) {
            $contextids = [];
            foreach (self::contexts($templateid) as $context) {
                $contextids = array_merge($contextids, $context->get_parent_context_ids(true));
            }
            $roles = stages::roles($templateid);
            if (!$roles) {
                continue;
            }
            [$rolesql, $roleparams] = $DB->get_in_or_equal(array_unique($roles));
            [$contextsql, $contextparams] = $DB->get_in_or_equal(array_unique($contextids));
            $select = "roleid $rolesql AND contextid $contextsql";
            $found = $DB->get_fieldset_select('role_assignments', 'userid', $select, [...$roleparams, ...$contextparams]);
            $userids += array_fill_keys($found, true);
        }
        return array_keys($userids);
    }

    /**
     * Whether someone holds a role for a template and may approve with it.
     *
     * @param int $templateid
     * @param int $roleid
     * @param int $userid
     * @return bool
     */
    private static function holds(int $templateid, int $roleid, int $userid): bool {
        global $DB;
        foreach (self::contexts($templateid) as $context) {
            [$insql, $params] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED);
            $params += ['roleid' => $roleid, 'userid' => $userid];
            $select = "roleid = :roleid AND userid = :userid AND contextid $insql";
            $found = $DB->get_fieldset_select('role_assignments', 'contextid', $select, $params);
            // Someone whose enrolment has ended or is suspended keeps the role in the course.
            $higher = array_diff($found, [$context->id]) || $context instanceof \core\context\system;
            if (
                $found && has_capability(stages::CAPABILITY, $context, $userid)
                && ($higher || is_enrolled($context, $userid, '', true))
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Where a role counts for a template: the site and the courses to complete.
     *
     * @param int $templateid
     * @return \context[]
     */
    private static function contexts(int $templateid): array {
        $contexts = [\core\context\system::instance()];
        foreach (completion_rule::courses($templateid) as $courseid) {
            $contexts[] = \core\context\course::instance($courseid, IGNORE_MISSING);
        }
        return array_filter($contexts);
    }

    /**
     * Templates in use with requests that wait.
     *
     * @return int[]
     */
    private static function open_templates(): array {
        global $DB;
        $sql = "SELECT DISTINCT r.templateid
                  FROM {tool_certledger_requests} r
                  JOIN {tool_certledger_templates} t ON t.id = r.templateid
                 WHERE r.status = 'pending' AND t.archived = 0";
        return array_map('intval', $DB->get_fieldset_sql($sql));
    }

    /**
     * Query for the requests that wait for someone. The conditions are those of can_sign().
     *
     * @param int $userid
     * @return array From and where, and parameters; the first is empty if nothing can be waiting
     */
    private static function waiting_sql(int $userid): array {
        $any = [];
        $params = ['recipient' => $userid, 'requester' => $userid, 'signer' => $userid];
        foreach (self::open_templates() as $templateid) {
            foreach (stages::roles($templateid) as $stage => $roleid) {
                if (self::holds($templateid, $roleid, $userid)) {
                    $n = count($any);
                    $any[] = "(r.templateid = :template{$n}
                               AND (SELECT COUNT(1)
                                      FROM {tool_certledger_signoffs} c
                                     WHERE c.requestid = r.id AND c.version = t.version) = :done{$n})";
                    $params += ["template{$n}" => $templateid, "done{$n}" => $stage - 1];
                }
            }
        }
        if (!$any) {
            return ['', []];
        }
        $where = implode(' OR ', $any);
        return ["FROM {tool_certledger_requests} r
                 JOIN {tool_certledger_templates} t ON t.id = r.templateid
                WHERE r.status = 'pending' AND r.userid <> :recipient AND r.requesterid <> :requester
                      AND NOT EXISTS (SELECT 1
                                        FROM {tool_certledger_signoffs} s
                                       WHERE s.requestid = r.id AND s.version = t.version AND s.userid = :signer)
                      AND ($where)", $params];
    }
}
