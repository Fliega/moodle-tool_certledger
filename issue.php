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
 * Issues a credential by hand.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_certledger_issue');

$form = new \tool_certledger\form\issue_form();
if ($form->is_cancelled()) {
    redirect(new moodle_url('/admin/search.php'));
}
if ($data = $form->get_data()) {
    $details = \tool_certledger\local\proctoring::details($data->proctoringreference, $data->proctoringhash);
    $outcome = \tool_certledger\local\issuing::start((int) $data->templateid, (int) $data->userid, details: $details);
    redirect(
        $outcome->issue ? new moodle_url('/admin/tool/certledger/verify.php', ['code' => $outcome->issue->code]) : $PAGE->url,
        get_string($outcome->issue ? 'issued' : 'requested', 'tool_certledger'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('issuecredential', 'tool_certledger'));
if (\tool_certledger\local\template_manager::menu()) {
    $form->display();
} else {
    echo $OUTPUT->notification(get_string('notemplates', 'tool_certledger'), \core\output\notification::NOTIFY_INFO, false);
}
echo $OUTPUT->footer();
