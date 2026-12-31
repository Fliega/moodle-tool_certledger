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
 * Orders printed copies of a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\integration\print_orders;
use tool_certledger\local\ledger;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
admin_externalpage_setup('tool_certledger_prints', '', null, new moodle_url('/admin/tool/certledger/print.php', ['id' => $id]));

$issue = $DB->get_record(ledger::TABLE, ['id' => $id], '*', MUST_EXIST);
if (!print_orders::is_available($issue)) {
    throw new \moodle_exception('error:noprint', 'tool_certledger');
}
$user = \core_user::get_user((int) $issue->userid, '*', MUST_EXIST);
$name = \tool_certledger\local\verifier::claims($id)['recipientname'] ?? fullname($user, true);
$countries = get_string_manager()->get_list_of_countries(true);
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\print_form($PAGE->url->out(false));
$form->set_data([
    'id' => $id,
    'recipient' => $name,
    'address' => implode("\n", array_filter([$user->address, $user->city, $countries[$user->country] ?? ''])),
]);

$listurl = new moodle_url('/admin/tool/certledger/prints.php');
if ($form->is_cancelled()) {
    redirect(new moodle_url('/admin/tool/certledger/index.php'));
}
if ($data = $form->get_data()) {
    print_orders::order($id, $data->recipient, $data->address, (int) $data->copies);
    redirect($listurl, get_string('printordered', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('orderprint', 'tool_certledger'));
echo html_writer::tag('p', get_string('orderprintintro', 'tool_certledger', [
    'credential' => format_string(json_decode($issue->payload)->template->name),
    'recipient' => s($name),
    'service' => format_string(print_orders::service((int) $issue->tenantid)->name),
]));
$form->display();
echo $OUTPUT->footer();
