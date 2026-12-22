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
use tool_certledger\local\ledger;
use tool_certledger\local\tenant\tenants;

/**
 * The list of tenants.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tenants_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $issued = $DB->get_records_sql_menu("SELECT tenantid, COUNT(id) FROM {" . ledger::TABLE . "} GROUP BY tenantid");
        $rows = [];
        foreach ($DB->get_records(tenants::TABLE, null, 'name, id') as $tenant) {
            $rows[] = [
                'name' => format_string($tenant->name, true, ['escape' => false]),
                'domain' => (string) $tenant->domain,
                'brand' => tenants::brand((int) $tenant->id),
                'issued' => (int) ($issued[$tenant->id] ?? 0),
                'limited' => (bool) $tenant->limited,
                'balance' => (int) $tenant->balance,
                'usedup' => $tenant->limited && $tenant->balance < 1,
                'editurl' => (new \moodle_url('/admin/tool/certledger/tenant.php', ['id' => $tenant->id]))->out(false),
                'quotaurl' => (new \moodle_url('/admin/tool/certledger/quota.php', ['id' => $tenant->id]))->out(false),
            ];
        }
        return [
            'tenants' => $rows,
            'hastenants' => (bool) $rows,
            'newurl' => (new \moodle_url('/admin/tool/certledger/tenant.php'))->out(false),
        ];
    }
}
