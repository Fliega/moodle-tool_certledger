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

namespace tool_certledger\output;

use core\output\renderer_base;
use tool_certledger\local\approval\stages;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\template_manager;
use tool_certledger\local\tenant\tenants;

/**
 * The list of credential templates.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class templates_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $rows = [];
        $courses = self::courses();
        $stages = self::stages();
        $tenants = $DB->get_records_menu(tenants::TABLE, null, '', 'id, name');
        foreach ($DB->get_records(template_manager::TABLE, null, 'archived, name, id') as $template) {
            $rows[] = [
                'id' => (int) $template->id,
                'name' => format_string($template->name, true, ['escape' => false]),
                'tenant' => format_string($tenants[$template->tenantid] ?? '', true, ['escape' => false]),
                'version' => (int) $template->version,
                'credits' => format_float((float) $template->ceucredits, 2, true, true),
                'validity' => $template->validitydays
                    ? get_string('numdays', '', $template->validitydays) : get_string('never'),
                'lifecycle' => self::lifecycle($template),
                'courses' => $courses[$template->id] ?? [],
                'stages' => $stages[$template->id] ?? [],
                'archived' => (bool) $template->archived,
                'designurl' => (new \moodle_url('/admin/tool/certledger/design.php', ['id' => $template->id]))->out(false),
                'editurl' => (new \moodle_url('/admin/tool/certledger/template.php', ['id' => $template->id]))->out(false),
            ];
        }
        return [
            'templates' => $rows,
            'hastemplates' => (bool) $rows,
            'newurl' => (new \moodle_url('/admin/tool/certledger/template.php'))->out(false),
            'actionurl' => (new \moodle_url('/admin/tool/certledger/templates.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * What happens around the expiry.
     *
     * @param \stdClass $template
     * @return string[]
     */
    private static function lifecycle(\stdClass $template): array {
        return array_values(array_filter([
            $template->gracedays ? get_string('gracesummary', 'tool_certledger', $template->gracedays) : null,
            $template->renewaldays ? get_string('renewalsummary', 'tool_certledger', $template->renewaldays) : null,
            $template->resetcourses ? get_string('resetsummary', 'tool_certledger') : null,
            renewal_fee::applies($template)
                ? get_string('feesummary', 'tool_certledger', renewal_fee::cost($template)) : null,
        ]));
    }

    /**
     * Names of the roles that have to approve, for all templates.
     *
     * @return array[] Lists by template id
     */
    private static function stages(): array {
        global $DB;
        $names = stages::names();
        $stages = [];
        foreach ($DB->get_records(stages::TABLE, null, 'templateid, stage') as $row) {
            $stages[$row->templateid][] = ['name' => $names[$row->roleid] ?? get_string('rolemissing', 'tool_certledger')];
        }
        return $stages;
    }

    /**
     * Names of the courses of all templates.
     *
     * @return array[] Lists by template id
     */
    private static function courses(): array {
        global $DB;
        $sql = "SELECT r.id, r.templateid, c.fullname
                  FROM {tool_certledger_courses} r
             LEFT JOIN {course} c ON c.id = r.courseid
              ORDER BY r.templateid, c.fullname, r.id";
        $courses = [];
        foreach ($DB->get_records_sql($sql) as $row) {
            $courses[$row->templateid][] = [
                'name' => $row->fullname === null ? '' : format_string($row->fullname, true, ['escape' => false]),
                'missing' => $row->fullname === null,
            ];
        }
        return $courses;
    }
}
