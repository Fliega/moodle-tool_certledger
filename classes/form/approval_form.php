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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to approve or reject a request.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class approval_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        foreach (['id', 'version', 'stage'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('textarea', 'note', get_string('note', 'tool_certledger'), ['rows' => 3, 'cols' => 50]);
        $mform->setType('note', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('note', 'approvalnote', 'tool_certledger');

        $buttons = [
            $mform->createElement('submit', 'approve', get_string('approve', 'tool_certledger')),
            $mform->createElement('submit', 'reject', get_string('reject', 'tool_certledger'), null, null, [
                'customclassoverride' => 'btn-secondary',
            ]),
            $mform->createElement('cancel'),
        ];
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Who rejects something has to say why.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!empty($data['reject']) && trim($data['note']) === '') {
            $errors['note'] = get_string('error:noreason', 'tool_certledger');
        }
        return $errors;
    }
}
