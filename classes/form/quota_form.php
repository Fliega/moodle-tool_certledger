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
 * Form to change the quota of a tenant.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quota_form extends \moodleform {
    /** @var int Largest change at once */
    private const MAX = 1000000;

    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('advcheckbox', 'limited', get_string('quotalimited', 'tool_certledger'));
        $mform->addHelpButton('limited', 'quotalimited', 'tool_certledger');

        $mform->addElement('text', 'amount', get_string('quotaamount', 'tool_certledger'), ['size' => 8]);
        $mform->setType('amount', PARAM_INT);
        $mform->setDefault('amount', 0);
        $mform->addHelpButton('amount', 'quotaamount', 'tool_certledger');

        $mform->addElement('text', 'reference', get_string('quotareference', 'tool_certledger'), ['size' => 30, 'maxlength' => 50]);
        $mform->setType('reference', PARAM_TEXT);
        $mform->addRule('reference', get_string('maximumchars', '', 50), 'maxlength', 50);
        $mform->addHelpButton('reference', 'quotareference', 'tool_certledger');

        $this->add_action_buttons();
    }

    /**
     * Checks the amount. Whether the balance is enough is decided when it is saved.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (abs($data['amount']) > self::MAX) {
            $errors['amount'] = get_string('error:quotaamount', 'tool_certledger', self::MAX);
        }
        return $errors;
    }
}
