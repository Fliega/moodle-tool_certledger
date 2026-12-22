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
 * Sends the PDF file of a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$print = optional_param('print', false, PARAM_BOOL);

require_login(null, false);
$context = \core\context\system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/admin/tool/certledger/document.php', ['id' => $id]));

$issue = $DB->get_record(\tool_certledger\local\ledger::TABLE, ['id' => $id], '*', MUST_EXIST);
if ($print || (int) $issue->userid !== (int) $USER->id) {
    require_capability('tool/certledger:viewledger', $context);
}

// Making the file can take a moment; other pages of the same person should not wait for it.
\core\session\manager::write_close();

$name = 'credential-' . substr($issue->code, 0, 8);
if ($print) {
    send_file(\tool_certledger\local\document::print_file($id), "{$name}-print.pdf", 0, 0, true, true, 'application/pdf');
}
$file = \tool_certledger\local\document::get_or_create($id);
send_stored_file($file, 0, 0, true, ['filename' => "{$name}.pdf", 'cacheability' => 'private']);
