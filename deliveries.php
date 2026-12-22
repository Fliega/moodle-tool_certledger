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
 * What was sent to another system, and what still waits.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_certledger\local\integration\connections;
use tool_certledger\local\integration\delivery_exception;
use tool_certledger\local\integration\outbox;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$url = new moodle_url('/admin/tool/certledger/deliveries.php', ['id' => $id]);
admin_externalpage_setup('tool_certledger_connections', '', null, $url);

$connection = $DB->get_record(connections::TABLE, ['id' => $id], '*', MUST_EXIST);

$cantest = in_array($connection->way, [connections::WEBHOOK, connections::PRINT], true);
if ($action === 'test' && $cantest && confirm_sesskey()) {
    try {
        outbox::test($connection);
    } catch (delivery_exception $e) {
        redirect($url, get_string('error:delivery', 'tool_certledger', s($e->reason)), null, notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('testdone', 'tool_certledger'), null, notification::NOTIFY_SUCCESS);
}
if ($action === 'retry' && confirm_sesskey()) {
    outbox::retry($id);
    redirect($url, get_string('retrydone', 'tool_certledger'), null, notification::NOTIFY_SUCCESS);
}

$questions = ['secret' => 'replacesecretconfirm', 'delete' => 'deleteconnectionconfirm'];
if (isset($questions[$action])) {
    if (optional_param('confirm', false, PARAM_BOOL) && confirm_sesskey()) {
        if ($action === 'delete') {
            connections::delete($id);
            $listurl = new moodle_url('/admin/tool/certledger/connections.php');
            redirect($listurl, get_string('connectiondeleted', 'tool_certledger'), null, notification::NOTIFY_SUCCESS);
        }
        connections::replace_secret($id);
        $connection = $DB->get_record(connections::TABLE, ['id' => $id], '*', MUST_EXIST);
        $message = get_string('secretshown', 'tool_certledger', connections::secret($connection));
        redirect($url, $message, null, notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string($questions[$action], 'tool_certledger', format_string($connection->name)),
        new moodle_url($url, ['action' => $action, 'confirm' => 1]),
        $url
    );
    echo $OUTPUT->footer();
    die;
}

$page = new \tool_certledger\output\deliveries_page($connection);

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($connection->name));
echo $OUTPUT->render_from_template('tool_certledger/deliveries', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
