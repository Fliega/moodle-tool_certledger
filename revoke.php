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
 * Revokes a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
admin_externalpage_setup('tool_certledger_ledger', '', null, new moodle_url('/admin/tool/certledger/revoke.php', ['id' => $id]));
require_capability('tool/certledger:revoke', \core\context\system::instance());

$issue = $DB->get_record('tool_certledger_issues', ['id' => $id], '*', MUST_EXIST);
$returnurl = new moodle_url('/admin/tool/certledger/index.php');
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\revoke_form($PAGE->url->out(false));
$form->set_data(['id' => $id]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    \tool_certledger\local\ledger::revoke($id, $data->reason, $data->note);
    redirect($returnurl, get_string('revoked', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$name = json_decode($issue->payload)->template->name;
$claims = \tool_certledger\local\verifier::claims($id);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('revokecredential', 'tool_certledger'));
echo html_writer::tag('p', get_string('revokeintro', 'tool_certledger', [
    'credential' => format_string($name),
    'recipient' => s($claims['recipientname'] ?? get_string('erased', 'tool_certledger')),
]));
$form->display();
echo $OUTPUT->footer();
