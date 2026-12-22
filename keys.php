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
 * Signing keys of the site.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_certledger_keys');

$action = optional_param('action', '', PARAM_ALPHA);
$url = new moodle_url('/admin/tool/certledger/keys.php');

if ($action === 'replace' && confirm_sesskey()) {
    \tool_certledger\local\signing\key_store::replace();
    redirect($url, get_string('keyscreated', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'testpdf' && confirm_sesskey()) {
    try {
        \tool_certledger\local\pades\pdf_signer::test();
    } catch (\tool_certledger\local\pades\signature_exception $e) {
        $message = get_string('pdfproblem', 'tool_certledger') . ' ' . s($e->debuginfo);
        redirect($url, $message, null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('testsignaturedone', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'testwallet' && confirm_sesskey()) {
    $address = \tool_certledger\local\oid4vci\metadata::unreachable();
    if ($address !== null) {
        $message = get_string('wallettestfailed', 'tool_certledger', s($address));
        redirect($url, $message, null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('wallettestdone', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'withdraw') {
    $id = required_param('id', PARAM_INT);
    if (optional_param('confirm', false, PARAM_BOOL) && confirm_sesskey()) {
        \tool_certledger\local\signing\key_store::withdraw($id);
        redirect($url, get_string('keywithdrawn', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $key = $DB->get_record(\tool_certledger\local\signing\key_store::TABLE, ['id' => $id], '*', MUST_EXIST);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('withdrawkeyconfirm', 'tool_certledger', s($key->kid)),
        new moodle_url($url, ['action' => 'withdraw', 'id' => $id, 'confirm' => 1]),
        $url
    );
    echo $OUTPUT->footer();
    die;
}

$page = new \tool_certledger\output\keys_page();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('keys', 'tool_certledger'));
echo $OUTPUT->render_from_template('tool_certledger/keys', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
