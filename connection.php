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
 * Creates or changes a connection to another system.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\form\connection_form;
use tool_certledger\local\integration\connections;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/admin/tool/certledger/connection.php', ['id' => $id]);
admin_externalpage_setup('tool_certledger_connections', '', null, $url);

$connection = $id ? $DB->get_record(connections::TABLE, ['id' => $id], '*', MUST_EXIST) : null;
// As a string the address keeps its number, so that people get back here if they have to log in again.
$form = new connection_form($url->out(false), ['connection' => $connection]);
if ($connection) {
    $values = clone $connection;
    // The token is never shown again.
    unset($values->token, $values->secret);
    $values->tenantid ??= connection_form::ALL_ISSUERS;
    $form->set_data($values);
}

if ($form->is_cancelled()) {
    redirect(new moodle_url('/admin/tool/certledger/connections.php'));
}
if ($data = $form->get_data()) {
    $data->tenantid = (int) $data->tenantid === connection_form::ALL_ISSUERS ? null : (int) $data->tenantid;
    $lost = $connection && (string) ($data->token ?? '') === '' && empty($data->removetoken) && isset($data->url)
        && connections::loses_token($connection, $data->url);
    $id = connections::save($data);
    $detailsurl = new moodle_url('/admin/tool/certledger/deliveries.php', ['id' => $id]);
    $message = get_string('changessaved');
    if (!$connection && $data->way !== connections::PROGRAM) {
        $connection = $DB->get_record(connections::TABLE, ['id' => $id], '*', MUST_EXIST);
        $message = get_string('secretshown', 'tool_certledger', connections::secret($connection));
    }
    if ($lost) {
        $message = get_string('tokenlost', 'tool_certledger');
        redirect($detailsurl, $message, null, \core\output\notification::NOTIFY_WARNING);
    }
    redirect($detailsurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($connection ? 'editconnection' : 'newconnection', 'tool_certledger'));
$form->display();
echo $OUTPUT->footer();
