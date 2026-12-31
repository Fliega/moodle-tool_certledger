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
 * Creates or changes a tenant.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\tenant\domain;
use tool_certledger\local\tenant\tenants;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/admin/tool/certledger/tenant.php', ['id' => $id]);
admin_externalpage_setup('tool_certledger_tenants', '', null, $url);

$returnurl = new moodle_url('/admin/tool/certledger/tenants.php');
$tenant = $id ? $DB->get_record(tenants::TABLE, ['id' => $id], '*', MUST_EXIST) : new stdClass();
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\tenant_form($url->out(false), ['domain' => (string) ($tenant->domain ?? '')]);

$draftid = file_get_submitted_draft_itemid('logo');
$context = \core\context\system::instance();
file_prepare_draft_area(
    $draftid,
    $context->id,
    'tool_certledger',
    tenants::FILEAREA,
    $id ?: null,
    tenants::LOGO_OPTIONS
);
$tenant->logo = $draftid;
$form->set_data($tenant);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $data->domain = domain::clean($data->domain);
    tenants::save($data);
    redirect($returnurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'edittenant' : 'newtenant', 'tool_certledger'));
$form->display();
echo $OUTPUT->footer();
