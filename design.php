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
 * The studio: design of the documents of a template.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/filelib.php');

use tool_certledger\local\design;
use tool_certledger\local\design_store;
use tool_certledger\local\document;
use tool_certledger\local\template_manager;

$id = required_param('id', PARAM_INT);
$url = new moodle_url('/admin/tool/certledger/design.php', ['id' => $id]);
admin_externalpage_setup('tool_certledger_templates', '', null, $url);

$template = $DB->get_record(template_manager::TABLE, ['id' => $id], '*', MUST_EXIST);
$current = design_store::of_template($template);
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\design_form($url->out(false), ['template' => $template, 'designid' => (int) $current->id]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/admin/tool/certledger/templates.php'));
}
if ($data = $form->get_data()) {
    $images = design_store::draft_images((int) $data->images);
    $design = design::from_json($data->design, design_store::hashes($images));
    if (isset($data->preview) || isset($data->previewprint)) {
        $pdf = document::preview($template, $design, $images, isset($data->previewprint));
        send_file($pdf, 'preview.pdf', 0, 0, true, false, 'application/pdf');
    }
    template_manager::set_design($id, $design, $images);
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$draftid = file_get_submitted_draft_itemid('images');
file_prepare_draft_area(
    $draftid,
    \core\context\system::instance()->id,
    'tool_certledger',
    design_store::FILEAREA,
    $current->id,
    \tool_certledger\form\design_form::IMAGE_OPTIONS
);
$form->set_data(['id' => $id, 'design' => $current->content, 'images' => $draftid]);

$name = format_string($template->name, true, ['context' => \core\context\system::instance(), 'escape' => false]);
echo $OUTPUT->header();
echo $OUTPUT->heading(s(get_string('designof', 'tool_certledger', $name)));
$form->display();
echo $OUTPUT->footer();
