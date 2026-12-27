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

declare(strict_types=1);

namespace tool_certledger\form;

use tool_certledger\local\integration\print_orders;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to order printed copies.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class print_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $numbers = range(1, print_orders::MAX_COPIES);
        $mform->addElement('select', 'copies', get_string('copies', 'tool_certledger'), array_combine($numbers, $numbers));

        $mform->addElement('text', 'recipient', get_string('parcelname', 'tool_certledger'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('recipient', PARAM_TEXT);
        $mform->addRule('recipient', null, 'required', null, 'client');
        $mform->addRule('recipient', get_string('maximumchars', '', 255), 'maxlength', 255);

        $mform->addElement('textarea', 'address', get_string('postaladdress', 'tool_certledger'), ['rows' => 5, 'cols' => 50]);
        $mform->setType('address', PARAM_RAW_TRIMMED);
        $mform->addRule('address', null, 'required', null, 'client');
        $mform->addRule('address', get_string('maximumchars', '', 1000), 'maxlength', 1000);
        $mform->addHelpButton('address', 'postaladdress', 'tool_certledger');

        $this->add_action_buttons(true, get_string('orderprint', 'tool_certledger'));
    }
}
