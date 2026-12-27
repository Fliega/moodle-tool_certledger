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
use tool_certledger\local\approval\approvers;
use tool_certledger\local\approval\progress;
use tool_certledger\local\approval\requests;
use tool_certledger\local\approval\stages;
use tool_certledger\local\grades;
use tool_certledger\local\template_manager;

/**
 * One request with everything an approver needs to know.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class approval_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $request
     * @param progress $progress
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $request,
        /** @var progress */
        private readonly progress $progress,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $request = $this->request;
        $template = $DB->get_record(template_manager::TABLE, ['id' => $request->templateid], '*', MUST_EXIST);
        $origin = json_decode($request->origin, true);
        $details = requests::details($request);
        $decisions = $this->decisions();
        return [
            'name' => format_string($template->name, true, ['escape' => false]),
            'description' => (string) $template->description,
            'status' => status_badge::export($request->status),
            'recipient' => $this->person((int) $request->userid, get_string('erased', 'tool_certledger')),
            'validity' => $template->validitydays ? get_string('numdays', '', $template->validitydays) : get_string('never'),
            'credits' => (float) $template->ceucredits > 0 ? format_float((float) $template->ceucredits, 2, true, true) : null,
            'source' => get_string('source:' . $origin['source'], 'tool_certledger'),
            'requester' => $request->requesterid ? $this->person((int) $request->requesterid) : null,
            'requested' => userdate($request->timecreated),
            'courses' => $this->courses($origin['courses'] ?? []),
            'grades' => grades::text($details),
            'proctoringreference' => $details['proctoringreference'] ?? null,
            'proctoringhash' => $details['proctoringhash'] ?? null,
            'open' => $this->progress->open,
            'stuck' => $this->progress->open && !approvers::exist($request, $this->progress),
            'stages' => $this->progress->open ? $this->stages() : [],
            'decisions' => $decisions,
            'hasdecisions' => (bool) $decisions,
        ];
    }

    /**
     * The stages of a request that waits.
     *
     * @return array[]
     */
    private function stages(): array {
        $rows = [];
        foreach ($this->progress->roles as $stage => $roleid) {
            $rows[] = [
                'role' => stages::name($roleid),
                'done' => $stage < $this->progress->stage,
                'current' => $stage === $this->progress->stage,
            ];
        }
        return $rows;
    }

    /**
     * All decisions, also those made before the template was changed.
     *
     * @return array[]
     */
    private function decisions(): array {
        global $DB;
        $rows = [];
        foreach ($DB->get_records(requests::SIGNOFFS, ['requestid' => $this->request->id], 'id') as $signoff) {
            $rows[] = [
                'role' => stages::name((int) $signoff->roleid),
                'person' => $this->person((int) $signoff->userid),
                'date' => userdate($signoff->timecreated),
                'status' => status_badge::export($signoff->decision),
                'note' => (string) $signoff->note,
                'outdated' => $this->progress->open && (int) $signoff->version !== $this->progress->version,
            ];
        }
        return $rows;
    }

    /**
     * Names of the courses that were completed.
     *
     * @param int[] $courseids
     * @return string|null
     */
    private function courses(array $courseids): ?string {
        global $DB;
        $names = array_map(
            fn(string $name): string => format_string($name, true, ['escape' => false]),
            $courseids ? $DB->get_fieldset_select(
                'course',
                'fullname',
                'id IN (' . implode(',', array_map('intval', $courseids)) . ') ORDER BY fullname'
            ) : []
        );
        return implode(', ', $names) ?: null;
    }

    /**
     * Name of a person.
     *
     * @param int $userid
     * @param string $missing Text if there is none
     * @return string
     */
    private function person(int $userid, string $missing = '-'): string {
        $user = $userid ? \core_user::get_user($userid) : null;
        return $user ? fullname($user, true) : $missing;
    }
}
