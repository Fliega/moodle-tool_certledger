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
 * Form to place a credential under legal hold or to end it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hold_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        // Says what the person has seen, in case someone else was faster.
        $mform->addElement('hidden', 'release');
        $mform->setType('release', PARAM_BOOL);
        if ($this->_customdata['held']) {
            $this->add_action_buttons(true, get_string('releasehold', 'tool_certledger'));
            return;
        }
        $mform->addElement('textarea', 'note', get_string('note', 'tool_certledger'), ['rows' => 3, 'cols' => 50]);
        $mform->setType('note', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('note', 'note', 'tool_certledger');
        $this->add_action_buttons(true, get_string('sethold', 'tool_certledger'));
    }
}
