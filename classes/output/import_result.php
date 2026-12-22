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

/**
 * What a CSV file would do, or has done.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_result implements \core\output\renderable, \core\output\templatable {
    /** @var int Rows with problems that are listed */
    private const MAX_PROBLEMS = 200;

    /**
     * Constructor.
     *
     * @param array $result From the importer
     * @param string $template Name of the template
     * @param int $iid Id of the file to confirm, 0 if the credentials were issued
     * @param int $templateid
     * @param bool $approval Whether the credentials need approval
     * @param int|null $left What is left of the quota before the file is confirmed, null if there is no limit
     */
    public function __construct(
        /** @var array */
        private readonly array $result,
        /** @var string */
        private readonly string $template,
        /** @var int */
        private readonly int $iid = 0,
        /** @var int */
        private readonly int $templateid = 0,
        /** @var bool */
        private readonly bool $approval = false,
        /** @var int|null */
        private readonly ?int $left = null,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        ['count' => $count, 'problems' => $problems] = $this->result;
        $url = new \moodle_url('/admin/tool/certledger/import.php');
        return [
            'summary' => get_string(
                ($this->iid ? 'importpreview' : 'importdone') . ($this->approval ? 'approval' : ''),
                'tool_certledger',
                ['count' => $count, 'template' => $this->template]
            ),
            'quotawarning' => $this->left !== null && $count > $this->left
                ? get_string('importquota', 'tool_certledger', $this->left) : null,
            'hasproblems' => (bool) $problems,
            'problemsummary' => get_string('importproblems', 'tool_certledger', count($problems)),
            'problems' => array_slice($problems, 0, self::MAX_PROBLEMS),
            'more' => max(0, count($problems) - self::MAX_PROBLEMS),
            'canconfirm' => $this->iid && $count,
            'iid' => $this->iid,
            'templateid' => $this->templateid,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
