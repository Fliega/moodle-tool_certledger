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
 * Orders for printed copies.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use tool_certledger\local\integration\print_orders;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_certledger_prints');

$retry = optional_param('retry', 0, PARAM_INT);
if ($retry && confirm_sesskey()) {
    print_orders::retry($retry);
    redirect($PAGE->url, get_string('printordered', 'tool_certledger'), null, notification::NOTIFY_SUCCESS);
}
$cancel = optional_param('cancelorder', 0, PARAM_INT);
if ($cancel && confirm_sesskey()) {
    print_orders::cancel($cancel);
    redirect($PAGE->url, get_string('printcancelled', 'tool_certledger'), null, notification::NOTIFY_SUCCESS);
}

$page = new \tool_certledger\output\prints_page(optional_param('page', 0, PARAM_INT));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('prints', 'tool_certledger'));
echo $OUTPUT->render_from_template('tool_certledger/prints', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
