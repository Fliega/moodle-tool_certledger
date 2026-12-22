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

use tool_certledger\local\csv_importer;
use tool_certledger\local\recipient_finder;
use tool_certledger\local\template_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/csvlib.class.php');

/**
 * Form to upload a CSV file with recipients.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('select', 'templateid', get_string('template', 'tool_certledger'), template_manager::menu());
        $mform->addRule('templateid', null, 'required', null, 'client');

        $mform->addElement('filepicker', 'csvfile', get_string('file'), null, ['accepted_types' => ['.csv', '.txt']]);
        $mform->addRule('csvfile', null, 'required', null, 'client');
        $mform->addElement('static', 'csvhint', '', get_string('csvhint', 'tool_certledger', [
            'columns' => implode(', ', recipient_finder::FIELDS),
            'max' => csv_importer::MAX_ROWS,
        ]));

        $delimiters = \csv_import_reader::get_delimiter_list();
        $mform->addElement('select', 'delimiter', get_string('csvdelimiter', 'tool_certledger'), $delimiters);
        $mform->setDefault('delimiter', 'comma');
        $mform->addElement('select', 'encoding', get_string('encoding', 'tool_certledger'), \core_text::get_encodings());
        $mform->setDefault('encoding', 'UTF-8');

        $this->add_action_buttons(true, get_string('preview'));
    }
}
