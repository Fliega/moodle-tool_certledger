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
 * Prepaid credentials of a tenant.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\tenant\quota;
use tool_certledger\local\tenant\tenants;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$url = new moodle_url('/admin/tool/certledger/quota.php', ['id' => $id]);
admin_externalpage_setup('tool_certledger_tenants', '', null, $url);

$tenant = $DB->get_record(tenants::TABLE, ['id' => $id], '*', MUST_EXIST);
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new \tool_certledger\form\quota_form($url->out(false));
$form->set_data(['id' => $id, 'limited' => $tenant->limited]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/admin/tool/certledger/tenants.php'));
}
if ($data = $form->get_data()) {
    try {
        quota::change($id, (bool) $data->limited, (int) $data->amount, $data->reference);
    } catch (\moodle_exception $e) {
        if ($e->errorcode !== 'error:quotanegative') {
            throw $e;
        }
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$page = new \tool_certledger\output\quota_page($tenant);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('quotaof', 'tool_certledger', format_string($tenant->name)));
echo $OUTPUT->render_from_template('tool_certledger/quota', $page->export_for_template($OUTPUT));
$form->display();
echo $OUTPUT->footer();
