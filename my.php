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
 * The own credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}

$PAGE->set_context(\core\context\user::instance($USER->id));
$PAGE->set_url(new moodle_url('/admin/tool/certledger/my.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('mycredentials', 'tool_certledger'));
$PAGE->set_heading(get_string('mycredentials', 'tool_certledger'));
$PAGE->navbar->add(get_string('profile'), new moodle_url('/user/profile.php', ['id' => $USER->id]));
$PAGE->navbar->add(get_string('mycredentials', 'tool_certledger'));

$renewpin = optional_param('renewpin', 0, PARAM_INT);
if ($renewpin && confirm_sesskey()) {
    $params = ['id' => $renewpin, 'userid' => $USER->id];
    $issue = $DB->get_record(\tool_certledger\local\ledger::TABLE, $params, 'id', MUST_EXIST);
    \tool_certledger\local\pin::renew((int) $issue->id);
    redirect($PAGE->url, get_string('pinrenewed', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$deleteexternal = optional_param('deleteexternal', 0, PARAM_INT);
if ($deleteexternal && confirm_sesskey()) {
    $params = ['id' => $deleteexternal, 'userid' => $USER->id];
    $external = $DB->get_record(\tool_certledger\local\vault::TABLE, $params, '*', MUST_EXIST);
    if (\tool_certledger\local\vault::can_delete($external)) {
        \tool_certledger\local\vault::delete((int) $external->id);
    }
    redirect($PAGE->url);
}

$page = new \tool_certledger\output\my_page((int) $USER->id);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_certledger/my', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
