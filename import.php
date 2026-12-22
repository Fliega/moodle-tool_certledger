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
 * Issues credentials to the people in a CSV file: upload, preview, confirm.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\approval\stages;
use tool_certledger\local\csv_importer;
use tool_certledger\local\tenant\quota;
use tool_certledger\output\import_result;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/csvlib.class.php');

admin_externalpage_setup('tool_certledger_import');

$iid = optional_param('iid', 0, PARAM_INT);
$menu = \tool_certledger\local\template_manager::menu();
$form = new \tool_certledger\form\import_form();
$result = null;
$error = null;

if ($form->is_cancelled()) {
    redirect(new moodle_url('/admin/search.php'));
}
if ($iid) {
    require_sesskey();
    $templateid = required_param('templateid', PARAM_INT);
    $reader = new csv_import_reader($iid, csv_importer::TYPE);
    if (!isset($menu[$templateid]) || !$reader->init()) {
        redirect($PAGE->url, get_string('error:csvgone', 'tool_certledger'), null, \core\output\notification::NOTIFY_ERROR);
    }
    // A long file must not block the other pages of this user.
    \core\session\manager::write_close();
    core_php_time_limit::raise();
    $rows = (new csv_importer($reader, $templateid))->run();
    $reader->cleanup();
    $approval = (bool) stages::roles($templateid);
    $result = new import_result($rows, $menu[$templateid], approval: $approval);
} else if ($data = $form->get_data()) {
    core_php_time_limit::raise();
    $iid = csv_import_reader::get_new_iid(csv_importer::TYPE);
    $reader = new csv_import_reader($iid, csv_importer::TYPE);
    $count = $reader->load_csv_content($form->get_file_content('csvfile'), $data->encoding, $data->delimiter);
    try {
        if ($count === false) {
            $error = $reader->get_error();
        } else if ($count > csv_importer::MAX_ROWS + 1) {
            $error = get_string('error:csvrows', 'tool_certledger', csv_importer::MAX_ROWS);
        } else {
            $templateid = (int) $data->templateid;
            $rows = (new csv_importer($reader, $templateid))->check();
            $approval = (bool) stages::roles($templateid);
            $result = new import_result($rows, $menu[$templateid], $iid, $templateid, $approval, quota::left($templateid));
        }
    } catch (\moodle_exception $e) {
        $error = $e->getMessage();
    }
    if ($error) {
        $reader->cleanup();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('import', 'tool_certledger'));
if ($error) {
    echo $OUTPUT->notification($error, \core\output\notification::NOTIFY_ERROR, false);
}
if ($result) {
    echo $OUTPUT->render_from_template('tool_certledger/import', $result->export_for_template($OUTPUT));
} else if ($menu) {
    $form->display();
} else {
    echo $OUTPUT->notification(get_string('notemplates', 'tool_certledger'), \core\output\notification::NOTIFY_INFO, false);
}
echo $OUTPUT->footer();
