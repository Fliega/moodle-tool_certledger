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

namespace tool_certledger\local\lifecycle;

use tool_certledger\event\courses_reset;
use tool_certledger\local\approval\requests;
use tool_certledger\local\chain;
use tool_certledger\local\completion_rule;
use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;
use tool_certledger\local\tenant\quota_exception;
use tool_certledger\task\notify_recipient;
use tool_certledger\task\renew_credential;

/**
 * Recertification: what happens when a credential can be renewed.
 *
 * From then on, a second credential can be issued while the first is still valid. If the template says so, the learner's results in
 * its courses are deleted once, so that the courses can be completed again.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renewal {
    /** @var string Note that the courses were reset */
    private const RESET = 'reset';

    /** @var string Note that the time for renewal has begun, for templates that reset nothing */
    private const BEGUN = 'renewal';

    /**
     * When a credential can be renewed. This follows the template as it is now.
     *
     * @param \stdClass $issue
     * @param \stdClass $template
     * @return int
     */
    public static function starts(\stdClass $issue, \stdClass $template): int {
        return $issue->timeexpires - $template->renewaldays * DAYSECS;
    }

    /**
     * Queues the work for all credentials that can be renewed since the last time.
     *
     * @return int Number of credentials
     */
    public static function queue(): int {
        $ids = self::due();
        foreach ($ids as $id) {
            $task = new renew_credential();
            $task->set_custom_data(['issueid' => $id]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        return count($ids);
    }

    /**
     * Renews a credential if the courses were completed again in the meantime, otherwise opens the way to complete them again.
     *
     * @param int $issueid
     * @return string For the log: outdated, renewed, quota, waiting, unpaid, begun, held or reset
     */
    public static function run(int $issueid): string {
        global $DB;
        if (!self::due($issueid)) {
            return 'outdated';
        }
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        $template = $DB->get_record(template_manager::TABLE, ['id' => $issue->templateid], '*', MUST_EXIST);
        try {
            $renewed = completion_rule::apply((int) $template->id, (int) $issue->userid);
        } catch (quota_exception) {
            // The next daily run tries it again. The courses must not be reset, as they are completed already.
            return 'quota';
        }
        if ($renewed) {
            return 'renewed';
        }
        if (requests::is_waiting((int) $template->id, (int) $issue->userid)) {
            // After a refusal this is tried again.
            return 'waiting';
        }
        if (completion_rule::is_fulfilled((int) $template->id, (int) $issue->userid)) {
            // Only the fee is missing. The courses must not be reset either.
            return 'unpaid';
        }
        if (!$template->resetcourses) {
            notices::mark($issueid, self::BEGUN);
            return 'begun';
        }
        if (hold::covers((int) $issue->userid)) {
            return 'held';
        }
        self::reset($issue);
        return 'reset';
    }

    /**
     * What to tell the holder about renewal.
     *
     * @param \stdClass $issue
     * @return string
     */
    public static function hint(\stdClass $issue): string {
        global $DB;
        $template = $DB->get_record(template_manager::TABLE, ['id' => $issue->templateid], '*', MUST_EXIST);
        if ($template->archived) {
            return get_string('message:renewalask', 'tool_certledger');
        }
        $courses = self::course_names((int) $template->id);
        $from = self::starts($issue, $template);
        $later = $from > \core\di::get(\core\clock::class)->time();
        $a = [
            'courses' => $courses,
            'date' => userdate($from, get_string('strftimedate', 'langconfig')),
            'cost' => renewal_fee::applies($template) ? renewal_fee::cost($template) : '',
        ];
        if (!$courses && $a['cost'] !== '') {
            return get_string($later ? 'message:renewalpaylater' : 'message:renewalpaynow', 'tool_certledger', $a);
        }
        $open = $courses && $template->resetcourses && !hold::covers((int) $issue->userid);
        $hint = match (true) {
            !$open => 'message:renewalask',
            $later => 'message:renewallater',
            default => 'message:renewalnow',
        };
        $text = get_string($hint, 'tool_certledger', $a);
        return $a['cost'] === '' ? $text : $text . ' ' . get_string('message:renewalfee', 'tool_certledger', $a);
    }

    /**
     * Names of the courses of a template.
     *
     * @param int $templateid
     * @return string
     */
    public static function course_names(int $templateid): string {
        global $DB;
        $courses = $DB->get_records_list('course', 'id', completion_rule::courses($templateid), 'fullname', 'id, fullname');
        return implode(', ', array_map(fn(\stdClass $course): string => format_string($course->fullname, true, [
            'context' => \core\context\course::instance($course->id),
            'escape' => false,
        ]), $courses));
    }

    /**
     * Credentials that can be renewed and for which nothing was done yet.
     *
     * @param int|null $issueid Only this one
     * @return int[]
     */
    private static function due(?int $issueid = null): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $params = [
            'now' => $now,
            'late' => $now - notices::LATE,
            'lategrace' => $now - notices::LATE,
            'reset' => self::RESET,
            'begun' => self::BEGUN,
        ];
        $sql = "SELECT i.id
                  FROM {tool_certledger_issues} i
                  JOIN {tool_certledger_templates} t ON t.id = i.templateid
                  JOIN {user} u ON u.id = i.userid
                 WHERE i.status = 'active' AND i.timeexpires > 0
                       AND i.timeexpires - t.renewaldays * " . DAYSECS . " <= :now
                       AND (i.timeexpires > :late OR i.graceuntil > :lategrace)
                       AND t.archived = 0 AND u.deleted = 0 AND u.suspended = 0
                       AND EXISTS (SELECT 1 FROM {tool_certledger_courses} c WHERE c.templateid = t.id)
                       AND NOT EXISTS (
                           SELECT 1
                             FROM {tool_certledger_notices} n
                            WHERE n.issueid = i.id AND ((t.resetcourses = 1 AND n.kind = :reset)
                                  OR (t.resetcourses = 0 AND n.kind = :begun)))
                       AND " . notices::NOT_REPLACED;
        if ($issueid) {
            $sql .= ' AND i.id = :issueid';
            $params['issueid'] = $issueid;
        }
        return array_map('intval', $DB->get_fieldset_sql($sql . ' ORDER BY i.id', $params));
    }

    /**
     * Deletes the results in the courses, and writes this down.
     *
     * @param \stdClass $issue
     */
    private static function reset(\stdClass $issue): void {
        $courses = array_values(array_filter(
            completion_rule::courses((int) $issue->templateid),
            fn(int $courseid): bool => !self::was_reset($courseid, $issue)
        ));
        foreach ($courses as $courseid) {
            course_reset::run($courseid, (int) $issue->userid);
        }
        chain::exclusive(function () use ($issue, $courses): void {
            notices::mark((int) $issue->id, self::RESET);
            chain::append((int) $issue->id, 'coursesreset', ['courses' => $courses], 0);
        });
        courses_reset::create_from_issue($issue, $courses)->trigger();
        notify_recipient::queue($issue, 'coursesreset');
    }

    /**
     * Whether a course was already reset for another credential since this one was issued. What the learner has done in the
     * course after that is new and must not be lost.
     *
     * @param int $courseid
     * @param \stdClass $issue
     * @return bool
     */
    private static function was_reset(int $courseid, \stdClass $issue): bool {
        global $DB;
        $sql = "SELECT 1
                  FROM {tool_certledger_notices} n
                  JOIN {tool_certledger_issues} i ON i.id = n.issueid
                  JOIN {tool_certledger_courses} c ON c.templateid = i.templateid
                 WHERE i.userid = :userid AND c.courseid = :courseid AND n.kind = :kind AND n.timecreated > :issued";
        return $DB->record_exists_sql($sql, [
            'userid' => $issue->userid,
            'courseid' => $courseid,
            'kind' => self::RESET,
            'issued' => $issue->timeissued,
        ]);
    }
}
