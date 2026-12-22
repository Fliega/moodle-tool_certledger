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

use core_completion\privacy\provider as completion_data;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\plugin\provider as activity_data;

/**
 * Deletes what one learner has done in a course, so that the course can be completed again.
 *
 * Moodle can only reset a course for everybody. Activities know how to delete the data of one person for privacy requests, so
 * this is used here, for all activities that count towards completion or have a grade.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_reset {
    /** @var string[] Activities in which others would miss the contributions. Only completion and grades are deleted there */
    private const SHARED = ['chat', 'data', 'forum', 'glossary', 'wiki', 'workshop'];

    /** @var string[] Column with the activity in the tables with exceptions for single learners, such as more time */
    private const OVERRIDES = ['assign' => 'assignid', 'lesson' => 'lessonid', 'quiz' => 'quiz'];

    /**
     * Deletes attempts, submissions, grades and completion of a learner. Enrolment, groups and exceptions stay.
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function run(int $courseid, int $userid): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return;
        }
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        $graded = self::graded($courseid);
        $activities = get_fast_modinfo($course)->get_cms();
        foreach ($activities as $cm) {
            $counts = $cm->completion != COMPLETION_TRACKING_NONE || isset($graded["{$cm->modname}-{$cm->instance}"]);
            if ($counts && !$cm->deletioninprogress && !in_array($cm->modname, self::SHARED, true)) {
                self::clear($cm, $user);
            }
        }
        grade_user_unenrol($courseid, $userid);

        // At the end, as deleting attempts and grades can change the completion.
        foreach ($activities as $cm) {
            completion_data::delete_completion($user, null, (int) $cm->id);
        }
        completion_data::delete_completion($user, $courseid);
        foreach (['completion', 'coursecompletion'] as $definition) {
            \cache::make('core', $definition)->delete("{$userid}_{$courseid}");
        }
    }

    /**
     * Activities with a grade.
     *
     * @param int $courseid
     * @return array With the keys type-instance
     */
    private static function graded(int $courseid): array {
        global $DB;
        $graded = [];
        foreach ($DB->get_records('grade_items', ['courseid' => $courseid, 'itemtype' => 'mod']) as $item) {
            $graded["{$item->itemmodule}-{$item->iteminstance}"] = true;
        }
        return $graded;
    }

    /**
     * Deletes the data of a learner in an activity.
     *
     * @param \cm_info $cm
     * @param \stdClass $user
     */
    private static function clear(\cm_info $cm, \stdClass $user): void {
        $component = "mod_{$cm->modname}";
        $provider = "\\{$component}\\privacy\\provider";
        if (!is_subclass_of($provider, activity_data::class)) {
            return;
        }
        $overrides = self::overrides($cm, (int) $user->id);
        $provider::delete_data_for_user(new approved_contextlist($user, $component, [$cm->context->id]));
        self::restore($cm, $overrides);
    }

    /**
     * Exceptions for a learner in an activity. A privacy request deletes them, but they are not results.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return \stdClass[]
     */
    private static function overrides(\cm_info $cm, int $userid): array {
        global $DB;
        $column = self::OVERRIDES[$cm->modname] ?? null;
        return $column ? $DB->get_records("{$cm->modname}_overrides", [$column => $cm->instance, 'userid' => $userid]) : [];
    }

    /**
     * Brings exceptions back, with their dates in the calendar.
     *
     * @param \cm_info $cm
     * @param \stdClass[] $overrides
     */
    private static function restore(\cm_info $cm, array $overrides): void {
        global $DB;
        if (!$overrides) {
            return;
        }
        foreach ($overrides as $override) {
            if (!$DB->record_exists("{$cm->modname}_overrides", ['id' => $override->id])) {
                $DB->insert_record("{$cm->modname}_overrides", $override);
            }
        }
        // Newer versions of Moodle have another name for the cache of the quiz.
        foreach (['overrides', 'quiz_overrides'] as $definition) {
            if (\cache_config::instance()->get_definition_by_id("mod_{$cm->modname}/{$definition}")) {
                \cache_helper::purge_by_definition("mod_{$cm->modname}", $definition);
            }
        }
        $instance = $DB->get_record($cm->modname, ['id' => $cm->instance], '*', MUST_EXIST);
        component_callback("mod_{$cm->modname}", 'refresh_events', [(int) $cm->course, $instance, $cm->get_course_module_record()]);
    }
}
