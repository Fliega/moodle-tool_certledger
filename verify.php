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
 * Public page to check a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Anyone may check a credential, so there is no login here.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../config.php');

$code = optional_param('code', '', PARAM_ALPHANUM);
// Only from the form: a PIN in an address would end up in logs.
$pin = data_submitted() ? optional_param('pin', null, PARAM_TEXT) : null;

$PAGE->set_context(\core\context\system::instance());
$PAGE->set_url(new moodle_url('/admin/tool/certledger/verify.php', $code === '' ? [] : ['code' => $code]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('verify', 'tool_certledger'));
$PAGE->set_heading(get_string('verify', 'tool_certledger'));

if (!get_config('tool_certledger', 'publicverify')) {
    require_login();
    require_capability('tool/certledger:viewledger', $PAGE->context);
}

// The address contains the code: keep it out of search engines and away from other sites.
header('X-Robots-Tag: noindex');
header('Referrer-Policy: same-origin');

$page = new \tool_certledger\output\verify_page($code, $pin);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_certledger/verify', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
