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
 * Course grades of the recipient on the day of issue. They are personal details: not public, and deleted on erasure.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grades {
    /** @var string Name of the detail */
    public const FIELD = 'grades';

    /**
     * The grades in the courses of a template as they are now.
     *
     * @param int $templateid
     * @param int $userid
     * @return string[] Details by name, empty if there are no grades
     */
    public static function details(int $templateid, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/querylib.php');
        $grades = [];
        foreach (completion_rule::courses($templateid) as $courseid) {
            $name = $DB->get_field('course', 'fullname', ['id' => $courseid]);
            $item = $name === false ? false : grade_get_course_grades($courseid, $userid);
            $grade = $item ? $item->grades[$userid]->grade ?? null : null;
            // False means that the grade could not be calculated. A course without anything to grade has a maximum of 0.
            if ($grade === null || $grade === false || $item->grademax <= 0) {
                continue;
            }
            $grades[] = [
                'course' => $courseid,
                'name' => $name,
                'grade' => self::number($grade),
                'max' => self::number($item->grademax),
            ];
        }
        return $grades ? [self::FIELD => json_encode($grades, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)] : [];
    }

    /**
     * Text for staff.
     *
     * @param string[] $details All personal details by name
     * @return string|null Null if there are no grades
     */
    public static function text(array $details): ?string {
        $grades = json_decode($details[self::FIELD] ?? '[]', true);
        return implode(', ', array_map(fn(array $grade): string => get_string('gradeof', 'tool_certledger', [
            'course' => format_string($grade['name'], true, ['escape' => false]),
            'grade' => format_float((float) $grade['grade'], 2, true, true),
            'max' => format_float((float) $grade['max'], 2, true, true),
        ]), $grades)) ?: null;
    }

    /**
     * A number that does not depend on the language.
     *
     * @param mixed $value
     * @return string
     */
    private static function number(mixed $value): string {
        return number_format((float) $value, 2, '.', '');
    }
}
