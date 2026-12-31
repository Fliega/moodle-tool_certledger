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
 * Review of an external credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\vault;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
admin_externalpage_setup('tool_certledger_vault', '', null, new moodle_url('/admin/tool/certledger/review.php', ['id' => $id]));

$returnurl = new moodle_url('/admin/tool/certledger/vault.php');
$record = $DB->get_record(vault::TABLE, ['id' => $id], '*', MUST_EXIST);
if ($record->status !== 'pending') {
    redirect($returnurl, get_string('error:externalreviewed', 'tool_certledger'), null, \core\output\notification::NOTIFY_ERROR);
}

// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\review_form($PAGE->url->out(false));
$form->set_data(['id' => $id]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $decision = empty($data->accept) ? 'rejected' : 'accepted';
    vault::review($id, $decision, $data->message);
    redirect($returnurl, get_string("external:{$decision}", 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$holder = \core_user::get_user((int) $record->userid, '*', MUST_EXIST);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('reviewexternal', 'tool_certledger'));
echo html_writer::tag('p', get_string('reviewintro', 'tool_certledger'));
echo $OUTPUT->render_from_template(
    'tool_certledger/external',
    \tool_certledger\output\external_details::export($record) + ['holder' => fullname($holder, true)]
);
$form->display();
echo $OUTPUT->footer();
