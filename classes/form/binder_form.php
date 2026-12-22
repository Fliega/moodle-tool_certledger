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

use tool_certledger\local\binder;
use tool_certledger\local\credits\report;
use tool_certledger\local\template_manager;
use tool_certledger\local\tenant\tenants;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to choose what goes into a binder for auditors.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class binder_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        // The answer is a file, so the page stays and the button has to work again.
        $mform->updateAttributes(['data-double-submit-protection' => 'off']);

        $now = \core\di::get(\core\clock::class)->time();
        $mform->addElement('date_selector', 'start', get_string('issuedfrom', 'tool_certledger'));
        $mform->setDefault('start', $now - YEARSECS);
        $mform->addElement('date_selector', 'end', get_string('issueduntil', 'tool_certledger'));
        $mform->setDefault('end', $now);

        $all = [0 => get_string('alltemplates', 'tool_certledger')];
        $label = get_string('template', 'tool_certledger');
        $mform->addElement('select', 'templateid', $label, $all + template_manager::menu(true));
        $issuers = [-1 => get_string('allissuers', 'tool_certledger'), 0 => get_string('siteitself', 'tool_certledger')]
            + tenants::menu();
        $mform->addElement('select', 'tenantid', get_string('issuer', 'tool_certledger'), $issuers);
        $mform->setDefault('tenantid', -1);

        $mform->addElement('advcheckbox', 'documents', get_string('binderdocuments', 'tool_certledger'));
        $mform->addHelpButton('documents', 'binderdocuments', 'tool_certledger');

        $this->add_action_buttons(false, get_string('download'));
    }

    /**
     * Checks period and size.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $period = self::period((object) $data);
        if ($period['start'] >= $period['end']) {
            $errors['end'] = get_string('error:period', 'tool_certledger');
        } else if (!empty($data['documents'])) {
            $tenantid = $data['tenantid'] < 0 ? null : (int) $data['tenantid'];
            if (report::count($period['start'], $period['end'], (int) $data['templateid'], $tenantid) > binder::MAX_DOCUMENTS) {
                $errors['documents'] = get_string('error:bindersize', 'tool_certledger', binder::MAX_DOCUMENTS);
            }
        }
        return $errors;
    }

    /**
     * The period with the whole last day.
     *
     * @param \stdClass $data
     * @return int[] With start, and with end, which is not part of the period
     */
    public static function period(\stdClass $data): array {
        $last = usergetdate((int) $data->end);
        return [
            'start' => (int) $data->start,
            'end' => make_timestamp($last['year'], $last['mon'], $last['mday'] + 1),
        ];
    }
}
