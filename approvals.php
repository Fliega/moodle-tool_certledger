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
 * Requests that wait for approval.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\approval\requests;

require_once(__DIR__ . '/../../../config.php');

$all = optional_param('all', false, PARAM_BOOL);
$pagenumber = optional_param('page', 0, PARAM_INT);

require_login(null, false);
$context = \core\context\system::instance();
$canviewall = has_capability('tool/certledger:viewledger', $context);
if ($all) {
    require_capability('tool/certledger:viewledger', $context);
} else if (!$canviewall && !\tool_certledger\local\approval\approvers::is_candidate((int) $USER->id)) {
    throw new required_capability_exception($context, 'tool/certledger:approve', 'nopermissions', '');
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/admin/tool/certledger/approvals.php', $all ? ['all' => 1] : []));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('approvals', 'tool_certledger'));
$PAGE->set_heading(get_string('approvals', 'tool_certledger'));

$selected = optional_param_array('selected', [], PARAM_ALPHANUMEXT);
if ($selected && confirm_sesskey()) {
    $count = 0;
    $problems = [];
    foreach ($selected as $value) {
        [$id, $version, $stage] = array_map('intval', array_pad(explode('-', $value), 3, 0));
        try {
            requests::sign($id, $version, $stage, 'approved');
            $count++;
        } catch (\dml_exception | \coding_exception $e) {
            throw $e;
        } catch (\moodle_exception $e) {
            $problems[] = $e->getMessage();
        }
    }
    if ($problems) {
        $message = get_string('approvalproblems', 'tool_certledger', count($problems));
        \core\notification::error($message . ' ' . s(implode(' ', array_unique($problems))));
    }
    redirect($PAGE->url, get_string('approveddone', 'tool_certledger', $count), null, \core\output\notification::NOTIFY_INFO);
}

$page = new \tool_certledger\output\approvals_page((int) $USER->id, $all, $canviewall, $pagenumber);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_certledger/approvals', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
