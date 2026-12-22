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

use tool_certledger\local\template_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to choose the credentials for smartcards.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cards_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        // The answer is a file, so the page stays and the button has to work again.
        $mform->updateAttributes(['data-double-submit-protection' => 'off']);

        $templates = template_manager::menu(true);
        $mform->addElement('select', 'templateid', get_string('template', 'tool_certledger'), $templates);
        $mform->addRule('templateid', null, 'required', null, 'client');

        $mform->addElement('date_selector', 'since', get_string('cardssince', 'tool_certledger'), ['optional' => true]);
        $mform->addHelpButton('since', 'cardssince', 'tool_certledger');

        $formats = [];
        foreach (\core\plugininfo\dataformat::get_enabled_plugins() as $format) {
            $formats[$format] = get_string('dataformat', "dataformat_{$format}");
        }
        $mform->addElement('select', 'dataformat', get_string('format', 'tool_certledger'), $formats);
        $mform->addRule('dataformat', null, 'required', null, 'client');

        $this->add_action_buttons(false, get_string('download'));
    }
}
