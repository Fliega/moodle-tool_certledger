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
 * Adds a credential from another issuer to the own credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\vault;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);
$context = \core\context\system::instance();
require_capability('tool/certledger:addexternal', $context);

$returnurl = new moodle_url('/admin/tool/certledger/my.php');
$PAGE->set_context(\core\context\user::instance($USER->id));
$PAGE->set_url(new moodle_url('/admin/tool/certledger/external.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('addexternal', 'tool_certledger'));
$PAGE->set_heading(get_string('addexternal', 'tool_certledger'));
$PAGE->navbar->add(get_string('mycredentials', 'tool_certledger'), $returnurl);
$PAGE->navbar->add(get_string('addexternal', 'tool_certledger'));

if (vault::count_waiting((int) $USER->id) >= vault::MAX_WAITING) {
    $message = get_string('error:externalmany', 'tool_certledger', vault::MAX_WAITING);
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_ERROR);
}

$form = new \tool_certledger\form\external_form();
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    vault::add((int) $USER->id, $data, (int) $data->file);
    redirect($returnurl, get_string('externaladded', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo html_writer::tag('p', get_string('externalintro', 'tool_certledger'));
$form->display();
echo $OUTPUT->footer();
