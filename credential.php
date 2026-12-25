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
 * Signed file of an own credential, for wallets and verifiers.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);
$reveal = array_filter(
    \tool_certledger\local\signing\sd_jwt::CLAIMS,
    fn(string $name): bool => (bool) optional_param($name, false, PARAM_BOOL)
);

require_login(null, false);
$PAGE->set_context(\core\context\user::instance($USER->id));
$PAGE->set_url(new moodle_url('/admin/tool/certledger/credential.php', ['id' => $id, 'format' => $format]));

$issue = $DB->get_record(\tool_certledger\local\ledger::TABLE, ['id' => $id], '*', MUST_EXIST);
// The file is as good as the person, so nobody else gets it, whatever their role is.
if ((int) $issue->userid !== (int) $USER->id || !isset(\tool_certledger\local\signing\export::FORMATS[$format])) {
    throw new \moodle_exception('error:noexport', 'tool_certledger');
}

$content = \tool_certledger\local\signing\export::make($id, $format, $reveal);
[$extension, $type] = \tool_certledger\local\signing\export::FORMATS[$format];
send_file($content, 'credential-' . substr($issue->code, 0, 8) . ".{$extension}", 0, 0, true, true, $type);
