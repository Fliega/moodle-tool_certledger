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
use tool_certledger\local\alerts\alerts;
use tool_certledger\local\anchors;

/**
 * Alerts for staff, the open ones first.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class alerts_page implements \core\output\renderable, \core\output\templatable {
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
        global $DB;
        $page = max(0, $this->page);
        $order = 'CASE WHEN timeclosed = 0 THEN 0 ELSE 1 END, id DESC';
        $records = $DB->get_records(alerts::TABLE, null, $order, '*', $page * self::PER_PAGE, self::PER_PAGE);
        $url = new \moodle_url('/admin/tool/certledger/alerts.php');
        $checked = (int) get_config('tool_certledger', 'ledgerchecked');
        $anchor = anchors::latest();
        return [
            'checked' => $checked ? self::date($checked) : null,
            'anchored' => $anchor ? self::date((int) $anchor->timestamped) : null,
            'alerts' => array_values(array_map(self::row(...), $records)),
            'hasalerts' => (bool) $records,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'paging' => $output->render(new \core\output\paging_bar(
                $DB->count_records(alerts::TABLE),
                $page,
                self::PER_PAGE,
                $url
            )),
        ];
    }

    /**
     * One alert.
     *
     * @param \stdClass $alert
     * @return array
     */
    private static function row(\stdClass $alert): array {
        $person = $alert->closedby ? \core_user::get_user((int) $alert->closedby) : false;
        return [
            'id' => (int) $alert->id,
            'text' => alerts::text($alert),
            'date' => self::date((int) $alert->timecreated),
            'open' => !$alert->timeclosed,
            'canclose' => !$alert->timeclosed && alerts::can_close($alert),
            'closed' => $alert->timeclosed ? self::date((int) $alert->timeclosed) : null,
            'closedby' => $person ? fullname($person, true) : null,
        ];
    }

    /**
     * Date and time.
     *
     * @param int $time
     * @return string
     */
    private static function date(int $time): string {
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }
}
