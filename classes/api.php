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

namespace tool_certledger;

use tool_certledger\local\completion_rule;
use tool_certledger\local\document;
use tool_certledger\local\integration\standing;
use tool_certledger\local\ledger;
use tool_certledger\local\sharing;
use tool_certledger\local\template_manager;
use tool_certledger\output\renewal_offer;
use tool_certledger\output\status_badge;

/**
 * What other plugins can use. Everything under tool_certledger\local can change without notice.
 *
 * Nothing here checks capabilities: whoever calls it has to decide who may see the result.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /**
     * Templates from which credentials can be issued.
     *
     * @return string[] Names by id, ready for output
     */
    public static function templates(): array {
        return template_manager::menu();
    }

    /**
     * Name and description of a template, even if it is archived.
     *
     * @param int $templateid
     * @return \stdClass|null With name (plain text), description and archived
     */
    public static function template(int $templateid): ?\stdClass {
        global $DB;
        $template = $DB->get_record(template_manager::TABLE, ['id' => $templateid], 'name, description, archived');
        if (!$template) {
            return null;
        }
        return (object) [
            'name' => sharing::plain($template->name),
            'description' => (string) $template->description,
            'archived' => (bool) $template->archived,
        ];
    }

    /**
     * Whether someone has a credential from a template that counts now: valid or in its grace period.
     *
     * @param int $templateid
     * @param int $userid
     * @return bool
     */
    public static function is_certified(int $templateid, int $userid): bool {
        return standing::of_person($templateid, $userid)->granted();
    }

    /**
     * The credential of a person from a template: the one that counts, or else the latest one.
     *
     * @param int $templateid
     * @param int $userid
     * @return array|null Null if there is none. Always has status (label and class of a badge) and granted; the rest only if
     *      the record was not changed: timeissued, timeexpires (0 for never), and verifyurl, documenturl (null if there is none)
     */
    public static function credential(int $templateid, int $userid): ?array {
        $standing = standing::of_person($templateid, $userid);
        if (!$standing->issue) {
            return null;
        }
        $result = ['status' => status_badge::export($standing->status), 'granted' => $standing->granted()];
        if ($standing->status === 'damaged') {
            return $result;
        }
        $issue = $standing->issue;
        $public = (bool) get_config('tool_certledger', 'publicverify');
        return $result + [
            'timeissued' => (int) $issue->timeissued,
            'timeexpires' => (int) $issue->timeexpires,
            'verifyurl' => $public ? sharing::public_url($issue->code, (int) $issue->tenantid)->out(false) : null,
            'documenturl' => document::url($issue),
        ];
    }

    /**
     * What the holder can do to renew the latest credential for a fee.
     *
     * @param int $templateid
     * @param int $userid
     * @return string|null A text, null if there is nothing to say
     */
    public static function renewal_text(int $templateid, int $userid): ?string {
        global $DB;
        $issues = $DB->get_records(ledger::TABLE, ['templateid' => $templateid, 'userid' => $userid], 'id DESC', '*', 0, 1);
        return $issues ? renewal_offer::export(reset($issues))['text'] ?? null : null;
    }

    /**
     * Courses that have to be completed for a credential.
     *
     * @param int $templateid
     * @param int $userid Whose completion is returned
     * @return array[] With id, name (plain text), available and completed. Deleted courses are left out. If the person may not
     *      see a course, available is false, and there is a note in place of the name
     */
    public static function courses(int $templateid, int $userid): array {
        global $DB;
        $ids = completion_rule::courses($templateid);
        $records = $DB->get_records_list('course', 'id', $ids, 'fullname', 'id, fullname, visible');
        $courses = [];
        foreach ($records as $course) {
            $select = 'course = ? AND userid = ? AND timecompleted > 0';
            $context = \core\context\course::instance($course->id);
            $available = $course->visible || has_capability('moodle/course:viewhiddencourses', $context, $userid);
            $courses[] = [
                'id' => (int) $course->id,
                'name' => $available ? format_string($course->fullname, true, ['context' => $context, 'escape' => false])
                    : get_string('coursehidden', 'tool_certledger'),
                'available' => $available,
                'completed' => $DB->record_exists_select('course_completions', $select, [$course->id, $userid]),
            ];
        }
        return $courses;
    }

    /**
     * Where people find their own credentials.
     *
     * @return \moodle_url
     */
    public static function my_url(): \moodle_url {
        return new \moodle_url('/admin/tool/certledger/my.php');
    }
}
