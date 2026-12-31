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

use tool_certledger\local\vault;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to add a credential from another issuer.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class external_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $texts = ['name' => get_string('name'), 'issuer' => get_string('issuer', 'tool_certledger')];
        foreach ($texts as $name => $label) {
            $mform->addElement('text', $name, $label, ['size' => 50, 'maxlength' => 255]);
            $mform->setType($name, PARAM_RAW_TRIMMED);
            $mform->addRule($name, null, 'required', null, 'client');
            $mform->addRule($name, get_string('maximumchars', '', 255), 'maxlength', 255);
        }
        $mform->addElement('text', 'reference', get_string('externalreference', 'tool_certledger'), [
            'size' => 30,
            'maxlength' => 100,
        ]);
        $mform->setType('reference', PARAM_RAW_TRIMMED);
        $mform->addRule('reference', get_string('maximumchars', '', 100), 'maxlength', 100);

        $mform->addElement('date_selector', 'timeissued', get_string('issuedon', 'tool_certledger'));
        $mform->addElement('date_selector', 'timeexpires', get_string('expireson', 'tool_certledger'), ['optional' => true]);

        $label = get_string('externalfile', 'tool_certledger');
        $mform->addElement('filemanager', 'file', $label, null, vault::file_options());
        $mform->addHelpButton('file', 'externalfile', 'tool_certledger');

        $this->add_action_buttons();
    }

    /**
     * Checks dates and file.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['timeissued'] > \core\di::get(\core\clock::class)->time()) {
            $errors['timeissued'] = get_string('error:externalfuture', 'tool_certledger');
        }
        if ($data['timeexpires'] && $data['timeexpires'] <= $data['timeissued']) {
            $errors['timeexpires'] = get_string('error:externalexpiry', 'tool_certledger');
        }
        if (!file_get_draft_area_info($data['file'])['filecount']) {
            $errors['file'] = get_string('error:nofile', 'tool_certledger');
        }
        return $errors;
    }
}
