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
 * Adds a credential of the person who is logged in to a wallet.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\ledger;
use tool_certledger\local\oid4vci\offers;
use tool_certledger\local\wallet\apple_pass;
use tool_certledger\local\wallet\google_pass;
use tool_certledger\local\wallet\wallets;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

require_login(null, false);
$PAGE->set_context(\core\context\user::instance($USER->id));
$PAGE->set_url(new moodle_url('/admin/tool/certledger/wallet.php', ['id' => $id]));

$issue = $DB->get_record(ledger::TABLE, ['id' => $id], '*', MUST_EXIST);
// A pass is as good as the person, so nobody else gets it, whatever their role is.
if ((int) $issue->userid !== (int) $USER->id || !wallets::accept($issue)) {
    throw new \moodle_exception('error:nowallet', 'tool_certledger');
}

$offer = null;
if ($action !== '') {
    require_sesskey();
    if (!(wallets::enabled()[$action] ?? false)) {
        throw new \moodle_exception('error:nowallet', 'tool_certledger');
    }
    if ($action === 'apple') {
        $pass = apple_pass::make($issue);
        send_file($pass, 'credential-' . substr($issue->code, 0, 8) . '.pkpass', 0, 0, true, true, apple_pass::TYPE);
    }
    if ($action === 'google') {
        redirect(google_pass::url($issue));
    }
    $offer = offers::create($issue);
}

$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('addtowallet', 'tool_certledger'));
$PAGE->set_heading(get_string('addtowallet', 'tool_certledger'));
$PAGE->navbar->add(get_string('mycredentials', 'tool_certledger'), new moodle_url('/admin/tool/certledger/my.php'));
$PAGE->navbar->add(get_string('addtowallet', 'tool_certledger'));

$page = new \tool_certledger\output\wallet_page($issue, $offer);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_certledger/wallet', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
