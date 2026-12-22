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
 * Payments for renewals.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\lifecycle\renewal_fee;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_certledger_payments');

$refund = optional_param('refund', 0, PARAM_INT);
if ($refund && confirm_sesskey()) {
    renewal_fee::refund($refund);
    redirect($PAGE->url, get_string('refundnoted', 'tool_certledger'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$page = new \tool_certledger\output\payments_page(optional_param('page', 0, PARAM_INT));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('payments', 'tool_certledger'));
echo $OUTPUT->render_from_template('tool_certledger/payments', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
