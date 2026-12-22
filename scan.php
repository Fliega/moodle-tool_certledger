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
 * Public page to check a PDF file.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Anyone may check a file, so there is no login here.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../config.php');

$PAGE->set_context(\core\context\system::instance());
$PAGE->set_url(new moodle_url('/admin/tool/certledger/scan.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('scan', 'tool_certledger'));
$PAGE->set_heading(get_string('scan', 'tool_certledger'));

if (!get_config('tool_certledger', 'publicverify')) {
    require_login();
    require_capability('tool/certledger:viewledger', $PAGE->context);
}

$scan = null;
$problem = null;
// The form has no field but the file, so data_submitted() would not notice it.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        // Without a login there are no draft files, so the file picker cannot be used. The file is read and forgotten.
        // PHP leaves out everything if the request is larger than the server allows.
        $file = $_FILES['pdf'] ?? ['error' => UPLOAD_ERR_INI_SIZE];
        $scan = \tool_certledger\local\scan::examine(\tool_certledger\local\scan::read_upload($file));
    } catch (\moodle_exception $e) {
        $problem = $e->getMessage();
    }
}
$page = new \tool_certledger\output\scan_page($scan, $problem);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_certledger/scan', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
