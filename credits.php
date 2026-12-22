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

/**
 * Credits of learners by year, and the list of credentials for regulators.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\credits\account;
use tool_certledger\local\credits\credit_year;
use tool_certledger\local\credits\report;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$year = optional_param('year', 0, PARAM_INT);
$templateid = optional_param('templateid', 0, PARAM_INT);
$tenantid = optional_param('tenantid', -1, PARAM_INT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);

admin_externalpage_setup('tool_certledger_credits');

$tenantid = $tenantid < 0 ? null : $tenantid;

$years = account::years();
$year = isset($years[$year]) ? $year : array_key_first($years);

if ($dataformat !== '') {
    core_php_time_limit::raise();
    \core\session\manager::write_close();
    \tool_certledger\event\report_exported::create_from_filter($year, $templateid, $dataformat, $tenantid)->trigger();
    $rows = report::rows(new credit_year($year), $templateid, $tenantid);
    \core\dataformat::download_data("credentials-{$year}", $dataformat, report::columns(), $rows);
    exit;
}

$page = new \tool_certledger\output\credits_page($year, $templateid, optional_param('page', 0, PARAM_INT), $tenantid);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('credits', 'tool_certledger'));
echo $OUTPUT->render_from_template('tool_certledger/credits', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
