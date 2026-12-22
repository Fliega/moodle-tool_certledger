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
 * List of credential templates.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_certledger_templates');

$id = optional_param('id', 0, PARAM_INT);
if ($id) {
    require_sesskey();
    \tool_certledger\local\template_manager::set_archived($id, required_param('archived', PARAM_BOOL));
    redirect($PAGE->url);
}

$page = new \tool_certledger\output\templates_page();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('templates', 'tool_certledger'));
echo $OUTPUT->render_from_template('tool_certledger/templates', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
