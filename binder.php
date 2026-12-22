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
 * Downloads a binder for auditors.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\form\binder_form;
use tool_certledger\local\binder;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/filelib.php');

admin_externalpage_setup('tool_certledger_binder');

$form = new binder_form();
if ($data = $form->get_data()) {
    core_php_time_limit::raise();
    raise_memory_limit(MEMORY_EXTRA);
    \core\session\manager::write_close();
    $period = binder_form::period($data);
    $tenantid = $data->tenantid < 0 ? null : (int) $data->tenantid;
    $binder = new binder($period['start'], $period['end'], (int) $data->templateid, $tenantid, (bool) $data->documents);
    send_temp_file($binder->make(), 'binder-' . userdate($period['start'], '%Y-%m-%d') . '.zip');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('binder', 'tool_certledger'));
echo html_writer::tag('p', get_string('binderintro', 'tool_certledger'));
$form->display();
echo $OUTPUT->footer();
