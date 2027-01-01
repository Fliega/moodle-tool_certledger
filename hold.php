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
 * Places a credential under legal hold or ends it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\ledger;
use tool_certledger\local\lifecycle\hold;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
admin_externalpage_setup('tool_certledger_ledger', '', null, new moodle_url('/admin/tool/certledger/hold.php', ['id' => $id]));
require_capability('tool/certledger:legalhold', \core\context\system::instance());

$issue = $DB->get_record(ledger::TABLE, ['id' => $id], '*', MUST_EXIST);
$held = (bool) $issue->legalhold;
$returnurl = new moodle_url('/admin/tool/certledger/index.php');
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\hold_form($PAGE->url->out(false), ['held' => $held]);
$form->set_data(['id' => $id, 'release' => (int) $held]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    if ($data->release) {
        hold::release($id);
    } else {
        hold::set($id, (string) ($data->note ?? ''));
    }
    $message = get_string($data->release ? 'holdreleased' : 'holdset', 'tool_certledger');
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$claims = \tool_certledger\local\verifier::claims($id);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('legalhold', 'tool_certledger'));
echo html_writer::tag('p', get_string($held ? 'releaseholdintro' : 'setholdintro', 'tool_certledger', [
    'credential' => format_string(json_decode($issue->payload)->template->name),
    'recipient' => s($claims['recipientname'] ?? get_string('erased', 'tool_certledger')),
]));
if ($held && (string) $issue->holdnote !== '') {
    echo html_writer::tag('p', get_string('note', 'tool_certledger') . ': ' . s($issue->holdnote));
}
if ($held && $issue->eraseonrelease) {
    echo $OUTPUT->notification(get_string('eraseonrelease', 'tool_certledger'), \core\output\notification::NOTIFY_WARNING, false);
}
$form->display();
echo $OUTPUT->footer();
