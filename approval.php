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
 * One request: details, and the decision of an approver.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\approval\approvers;
use tool_certledger\local\approval\progress;
use tool_certledger\local\approval\requests;

require_once(__DIR__ . '/../../../config.php');

$id = required_param('id', PARAM_INT);

require_login(null, false);
$context = \core\context\system::instance();
$listurl = new moodle_url('/admin/tool/certledger/approvals.php');

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/admin/tool/certledger/approval.php', ['id' => $id]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('approval', 'tool_certledger'));
$PAGE->set_heading(get_string('approval', 'tool_certledger'));
$PAGE->navbar->add(get_string('approvals', 'tool_certledger'), $listurl);
$PAGE->navbar->add(get_string('approval', 'tool_certledger'));

$request = $DB->get_record(requests::TABLE, ['id' => $id]);
if (!$request || !approvers::can_view($request, (int) $USER->id)) {
    throw new required_capability_exception($context, 'tool/certledger:approve', 'nopermissions', '');
}
$progress = progress::of($request);
$form = null;
if (approvers::can_sign($request, $progress, (int) $USER->id)) {
    // As a string the address keeps its number, so that people get back here if they have to log in again.
    $form = new \tool_certledger\form\approval_form($PAGE->url->out(false));
    if ($form->is_cancelled()) {
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        $decision = empty($data->approve) ? 'rejected' : 'approved';
        try {
            $issue = requests::sign($id, (int) $data->version, (int) $data->stage, $decision, $data->note);
        } catch (\tool_certledger\local\tenant\quota_exception $e) {
            redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        $message = get_string($issue ? 'issued' : "request:{$decision}", 'tool_certledger');
        redirect($listurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $form->set_data(['id' => $id, 'version' => $progress->version, 'stage' => $progress->stage]);
}

$page = new \tool_certledger\output\approval_page($request, $progress);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_certledger/approval', $page->export_for_template($OUTPUT));
if ($form) {
    echo $OUTPUT->heading(get_string('yourdecision', 'tool_certledger'), 3);
    echo html_writer::tag('p', get_string('approvalintro', 'tool_certledger'));
    $form->display();
}
echo $OUTPUT->footer();
