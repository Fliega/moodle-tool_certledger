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

use tool_certledger\local\approval\requests;
use tool_certledger\local\approval\stages;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a credential template.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('name'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255);

        $mform->addElement('textarea', 'description', get_string('description'), ['rows' => 4, 'cols' => 50]);
        $mform->setType('description', PARAM_TEXT);
        $mform->addHelpButton('description', 'description', 'tool_certledger');

        $mform->addElement('text', 'validitydays', get_string('validitydays', 'tool_certledger'), ['size' => 6]);
        $mform->setType('validitydays', PARAM_INT);
        $mform->setDefault('validitydays', 0);
        $mform->addHelpButton('validitydays', 'validitydays', 'tool_certledger');

        $mform->addElement('float', 'ceucredits', get_string('ceucredits', 'tool_certledger'), ['size' => 6]);
        $mform->setDefault('ceucredits', 0);
        $mform->addHelpButton('ceucredits', 'ceucredits', 'tool_certledger');

        $mform->addElement('course', 'courses', get_string('courses', 'tool_certledger'), [
            'multiple' => true,
            'onlywithcompletion' => true,
        ]);
        $mform->addHelpButton('courses', 'courses', 'tool_certledger');

        $this->add_stages();
        $this->add_action_buttons();
    }

    /**
     * Fields for the stages of approval, with one more than there are.
     */
    private function add_stages(): void {
        $mform = $this->_form;
        $roles = $this->_customdata['stages'] ?? [];
        $repeated = [
            $mform->createElement(
                'select',
                'stages',
                get_string('approvalstage', 'tool_certledger', '{no}'),
                [0 => get_string('none')] + stages::menu($roles)
            ),
        ];
        $options = ['stages' => ['type' => PARAM_INT, 'helpbutton' => ['approvalstage', 'tool_certledger']]];
        $label = get_string('addstage', 'tool_certledger');
        $this->repeat_elements($repeated, count($roles) + 1, $options, 'stagecount', 'addstage', 1, $label, true);
    }

    /**
     * Checks numbers and stages.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['validitydays'] < 0 || $data['validitydays'] > 36500) {
            $errors['validitydays'] = get_string('error:validitydays', 'tool_certledger');
        }
        if ($data['ceucredits'] < 0 || $data['ceucredits'] > 9999) {
            $errors['ceucredits'] = get_string('error:ceucredits', 'tool_certledger');
        }
        if (!array_filter($data['stages'] ?? []) && !empty($data['id']) && requests::count_waiting((int) $data['id'])) {
            $errors['stages[0]'] = get_string('error:stagesneeded', 'tool_certledger');
        }
        return $errors;
    }
}
