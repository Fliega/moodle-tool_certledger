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
 * With a role in a course with separate groups, someone decides only on people of their own groups in this course.
 * Nobody decides on their own credential, on one they asked for, or at two stages of the same request.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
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
        if ($DB->record_exists(requests::SIGNOFFS, $signed)) {
            return false;
        }
        $courseids = self::reach((int) $request->templateid, $role, $userid);
        if (!$courseids) {
            return $courseids === null;
        }
        [$select, $params] = self::common_group_sql($courseids, $userid, 'r.userid', 'g');
        $sql = "SELECT 1 FROM {tool_certledger_requests} r WHERE r.id = :requestid AND $select";
        return $DB->record_exists_sql($sql, $params + ['requestid' => $request->id]);
    }

    /**
     * Whether there is anybody who may decide on a request now.
     *
     * @param \stdClass $request
     * @param progress $progress
     * @return bool
     */
    public static function exist(\stdClass $request, progress $progress): bool {
        $userids = $progress->role() ? self::holders((int) $request->templateid, [$progress->role()]) : [];
        foreach ($userids as $userid) {
            if (self::can_sign($request, $progress, (int) $userid)) {
                return true;
            }
        }
        return false;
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
        $userids = [];
        foreach (self::open_templates() as $templateid) {
            $userids += array_fill_keys(self::holders($templateid, stages::roles($templateid)), true);
        }
        return array_keys($userids);
    }

    /**
     * People to whom one of the roles is assigned where it counts for a template, without accounts that cannot log in.
     *
     * @param int $templateid
     * @param int[] $roles
     * @return int[] User ids; whether they may approve is not checked
     */
    private static function holders(int $templateid, array $roles): array {
        global $DB;
        if (!$roles) {
            return [];
        }
        $contextids = [];
        foreach (self::contexts($templateid) as $context) {
            $contextids = array_merge($contextids, $context->get_parent_context_ids(true));
        }
        [$rolesql, $roleparams] = $DB->get_in_or_equal(array_unique($roles));
        [$contextsql, $contextparams] = $DB->get_in_or_equal(array_unique($contextids));
        $sql = "SELECT DISTINCT a.userid
                  FROM {role_assignments} a
                  JOIN {user} u ON u.id = a.userid
                 WHERE a.roleid $rolesql AND a.contextid $contextsql AND u.deleted = 0 AND u.suspended = 0 AND u.auth <> 'nologin'";
        return $DB->get_fieldset_sql($sql, [...$roleparams, ...$contextparams]);
    }

    /**
     * For whom someone may approve with a role for a template.
     *
     * @param int $templateid
     * @param int $roleid
     * @param int $userid
     * @return int[]|null Null for everybody, otherwise the courses in which a common group is needed; empty for nobody
     */
    private static function reach(int $templateid, int $roleid, int $userid): ?array {
        global $DB;
        $courseids = [];
        foreach (self::contexts($templateid) as $context) {
            [$insql, $params] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED);
            $params += ['roleid' => $roleid, 'userid' => $userid];
            $select = "roleid = :roleid AND userid = :userid AND contextid $insql";
            $found = $DB->get_fieldset_select('role_assignments', 'contextid', $select, $params);
            if (!$found || !has_capability(stages::CAPABILITY, $context, $userid)) {
                continue;
            }
            if (array_diff($found, [$context->id]) || $context instanceof \core\context\system) {
                return null;
            }
            // Someone whose enrolment has ended or is suspended keeps the role in the course.
            if (!is_enrolled($context, $userid, '', true)) {
                continue;
            }
            $separate = (int) get_course($context->instanceid)->groupmode === SEPARATEGROUPS;
            if (!$separate || has_capability('moodle/site:accessallgroups', $context, $userid)) {
                return null;
            }
            $courseids[] = (int) $context->instanceid;
        }
        return $courseids;
    }

    /**
     * Condition that a recipient shares a group with an approver in one of some courses.
     *
     * Groups that take no part in activities, for example those only for messages, do not separate anybody.
     *
     * @param int[] $courseids
     * @param int $userid Approver
     * @param string $recipient Column with the recipient
     * @param string $prefix For the names of the parameters
     * @return array Condition and parameters
     */
    private static function common_group_sql(array $courseids, int $userid, string $recipient, string $prefix): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, "{$prefix}course");
        $sql = "EXISTS (SELECT 1
                          FROM {groups_members} mine
                          JOIN {groups} g ON g.id = mine.groupid AND g.participation = 1
                          JOIN {groups_members} theirs ON theirs.groupid = mine.groupid
                         WHERE mine.userid = :{$prefix}user AND theirs.userid = {$recipient} AND g.courseid {$insql})";
        return [$sql, $params + ["{$prefix}user" => $userid]];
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
                $courseids = self::reach($templateid, $roleid, $userid);
                // Null means everybody, an empty list nobody. A request waits at the stage after its last sign-off, and only
                // those for the current version of the template count.
                if ($courseids !== []) {
                    $n = count($any);
                    [$groups, $groupparams] = $courseids
                        ? self::common_group_sql($courseids, $userid, 'r.userid', "g{$n}") : ['1 = 1', []];
                    $any[] = "(r.templateid = :template{$n}
                               AND (SELECT COUNT(1)
                                      FROM {tool_certledger_signoffs} c
                                     WHERE c.requestid = r.id AND c.version = t.version) = :done{$n}
                               AND $groups)";
                    $params += $groupparams + ["template{$n}" => $templateid, "done{$n}" => $stage - 1];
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
