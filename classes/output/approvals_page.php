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
use tool_certledger\local\template_manager;

/**
 * The list of requests: those that wait for the person who is logged in, or all of them.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class approvals_page implements \core\output\renderable, \core\output\templatable {
    /** @var int */
    private const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param int $userid
     * @param bool $all All requests; the caller checks whether the person may see them
     * @param bool $canviewall Whether to offer the list of all requests
     * @param int $page Page of the list, from 0
     */
    public function __construct(
        /** @var int */
        private readonly int $userid,
        /** @var bool */
        private readonly bool $all,
        /** @var bool */
        private readonly bool $canviewall,
        /** @var int */
        private readonly int $page = 0,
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
        $url = new \moodle_url('/admin/tool/certledger/approvals.php');
        $allurl = new \moodle_url($url, ['all' => 1]);
        $page = max(0, $this->page);
        $offset = $page * self::PER_PAGE;
        if ($this->all) {
            $total = $DB->count_records(requests::TABLE);
            $requests = $DB->get_records(requests::TABLE, null, 'id DESC', '*', $offset, self::PER_PAGE);
        } else {
            $total = approvers::count_waiting($this->userid);
            $requests = approvers::waiting($this->userid, $offset, self::PER_PAGE);
        }
        $templates = $requests ? $DB->get_records_list(
            template_manager::TABLE,
            'id',
            array_unique(array_column($requests, 'templateid')),
            '',
            'id, name'
        ) : [];
        return [
            'views' => $this->canviewall ? [
                ['label' => get_string('approvalsmine', 'tool_certledger'), 'url' => $url->out(false), 'current' => !$this->all],
                ['label' => get_string('approvalsall', 'tool_certledger'), 'url' => $allurl->out(false), 'current' => $this->all],
            ] : [],
            'requests' => array_values(array_map(
                fn(\stdClass $request): array => $this->row($request, $templates[$request->templateid]->name),
                $requests
            )),
            'hasrequests' => (bool) $requests,
            'canselect' => !$this->all && $requests,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'paging' => $output->render(new \core\output\paging_bar(
                $total,
                $page,
                self::PER_PAGE,
                $this->all ? $allurl : $url
            )),
        ];
    }

    /**
     * One request.
     *
     * @param \stdClass $request
     * @param string $template Name of the template
     * @return array
     */
    private function row(\stdClass $request, string $template): array {
        $progress = progress::of($request);
        $user = $request->userid ? \core_user::get_user((int) $request->userid) : null;
        return [
            'id' => (int) $request->id,
            'name' => format_string($template, true, ['escape' => false]),
            'recipient' => $user ? fullname($user, true) : get_string('erased', 'tool_certledger'),
            'requested' => userdate($request->timecreated, get_string('strftimedate', 'langconfig')),
            'stage' => $progress->role() ? get_string('stageof', 'tool_certledger', [
                'stage' => $progress->stage,
                'count' => count($progress->roles),
                'role' => stages::name($progress->role()),
            ]) : null,
            'status' => status_badge::export($request->status),
            'value' => "{$request->id}-{$progress->version}-{$progress->stage}",
            'url' => (new \moodle_url('/admin/tool/certledger/approval.php', ['id' => $request->id]))->out(false),
        ];
    }
}
