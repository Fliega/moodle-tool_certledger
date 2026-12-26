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
use tool_certledger\local\credits\account;
use tool_certledger\local\credits\credit_year;
use tool_certledger\local\template_manager;
use tool_certledger\local\tenant\tenants;

/**
 * Credits of all learners in a year.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credits_page implements \core\output\renderable, \core\output\templatable {
    /** @var int */
    private const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param int $year Calendar year in which the year starts
     * @param int $templateid 0 for all
     * @param int $page Page of the list, from 0
     * @param int|null $tenantid 0 for the site itself, null for all
     */
    public function __construct(
        /** @var int */
        private readonly int $year,
        /** @var int */
        private readonly int $templateid,
        /** @var int */
        private readonly int $page,
        /** @var int|null */
        private readonly ?int $tenantid = null,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $year = new credit_year($this->year);
        $page = max(0, $this->page);
        $users = account::users($year, $this->templateid, $page * self::PER_PAGE, self::PER_PAGE, $this->tenantid);
        $url = new \moodle_url('/admin/tool/certledger/credits.php');
        $filter = ['year' => $this->year, 'templateid' => $this->templateid, 'tenantid' => $this->tenantid ?? -1];
        $tenants = tenants::menu();
        $issuers = [-1 => get_string('allissuers', 'tool_certledger'), 0 => get_string('siteitself', 'tool_certledger')] + $tenants;
        $templates = [0 => get_string('alltemplates', 'tool_certledger')] + template_manager::menu(true);
        return [
            'actionurl' => $url->out(false),
            'years' => self::options(account::years(), $this->year),
            'templates' => self::options($templates, $this->templateid),
            'hastenants' => (bool) $tenants,
            'tenants' => self::options($issuers, $this->tenantid ?? -1),
            'users' => array_values(array_map(fn(\stdClass $user): array => [
                'name' => fullname($user, true),
                'amount' => (int) $user->amount,
                'credits' => format_float((float) $user->credits, 2, true, true),
            ], $users)),
            'hasusers' => (bool) $users,
            'paging' => $output->render(new \core\output\paging_bar(
                account::count_users($year, $this->templateid, $this->tenantid),
                $page,
                self::PER_PAGE,
                new \moodle_url($url, $filter)
            )),
            'download' => $output->download_dataformat_selector(
                get_string('exportyear', 'tool_certledger'),
                $url->out(false),
                'dataformat',
                $filter
            ),
        ];
    }

    /**
     * Options of a menu.
     *
     * @param string[] $labels By value
     * @param int $selected
     * @return array[]
     */
    private static function options(array $labels, int $selected): array {
        return array_map(
            fn(int $value, string $label): array => ['value' => $value, 'label' => $label, 'selected' => $value === $selected],
            array_keys($labels),
            // The names are escaped already, and the template does it again.
            array_map(fn(string $label): string => html_entity_decode($label, ENT_QUOTES), $labels)
        );
    }
}
