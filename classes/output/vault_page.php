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
use tool_certledger\local\vault;

/**
 * The list of external credentials for reviewers. Those that wait come first.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vault_page implements \core\output\renderable, \core\output\templatable {
    /** @var int */
    private const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param int $page Page of the list, from 0
     */
    public function __construct(
        /** @var int */
        private readonly int $page,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB, $USER;
        $page = max(0, $this->page);
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT e.*, $names
                  FROM {" . vault::TABLE . "} e
                  JOIN {user} u ON u.id = e.userid
              ORDER BY CASE WHEN e.status = 'pending' THEN 0 ELSE 1 END, e.id DESC";
        $rows = [];
        foreach ($DB->get_records_sql($sql, [], $page * self::PER_PAGE, self::PER_PAGE) as $record) {
            $open = $record->status === 'pending' && (int) $record->userid !== (int) $USER->id;
            $rows[] = external_details::export($record) + [
                'holder' => fullname($record, true),
                'reviewurl' => $open
                    ? (new \moodle_url('/admin/tool/certledger/review.php', ['id' => $record->id]))->out(false) : null,
            ];
        }
        $url = new \moodle_url('/admin/tool/certledger/vault.php');
        return [
            'credentials' => $rows,
            'hascredentials' => (bool) $rows,
            'paging' => $output->render(new \core\output\paging_bar(
                $DB->count_records(vault::TABLE),
                $page,
                self::PER_PAGE,
                $url
            )),
        ];
    }
}
