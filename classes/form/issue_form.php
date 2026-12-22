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

use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to issue a credential by hand.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('select', 'templateid', get_string('template', 'tool_certledger'), template_manager::menu());
        $mform->addRule('templateid', null, 'required', null, 'client');

        $mform->addElement('autocomplete', 'userid', get_string('recipient', 'tool_certledger'), [], [
            'ajax' => 'core_user/form_user_selector',
            'multiple' => false,
            'valuehtmlcallback' => function ($userid): string {
                $user = \core_user::get_user((int) $userid);
                return $user ? s(fullname($user, true)) : '';
            },
        ]);
        $mform->addRule('userid', null, 'required', null, 'client');

        $this->add_action_buttons(true, get_string('issuecredential', 'tool_certledger'));
    }

    /**
     * Checks the recipient.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $user = \core_user::get_user((int) ($data['userid'] ?? 0));
        if (!$user || $user->deleted || $user->suspended || isguestuser($user)) {
            $errors['userid'] = get_string('error:user', 'tool_certledger');
        } else if (ledger::has_valid((int) $data['templateid'], (int) $user->id)) {
            $errors['userid'] = get_string('error:alreadyissued', 'tool_certledger');
        }
        return $errors;
    }
}
