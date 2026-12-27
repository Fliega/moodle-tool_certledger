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
use tool_certledger\local\frameworks;
use tool_certledger\local\tenant\tenants;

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
        $mform->setType('description', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('description', 'description', 'tool_certledger');

        if ($tenants = tenants::menu()) {
            $options = [0 => get_string('siteitself', 'tool_certledger')] + $tenants;
            $mform->addElement('select', 'tenantid', get_string('issuer', 'tool_certledger'), $options);
            $mform->addHelpButton('tenantid', 'tenantid', 'tool_certledger');
        }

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
        $this->add_lifecycle();
        $this->add_frameworks();
        $this->add_action_buttons();
    }

    /**
     * Fields for expiry and renewal. They are folded away, as most templates do not need them.
     */
    private function add_lifecycle(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'lifecycle', get_string('lifecycle', 'tool_certledger'));
        foreach (['gracedays', 'renewaldays'] as $field) {
            $mform->addElement('text', $field, get_string($field, 'tool_certledger'), ['size' => 6]);
            $mform->setType($field, PARAM_INT);
            $mform->setDefault($field, 0);
            $mform->addHelpButton($field, $field, 'tool_certledger');
        }
        $mform->addElement('advcheckbox', 'resetcourses', get_string('resetcourses', 'tool_certledger'));
        $mform->addHelpButton('resetcourses', 'resetcourses', 'tool_certledger');
        $this->add_fee();
    }

    /**
     * Fields for the fee for renewal.
     */
    private function add_fee(): void {
        $mform = $this->_form;
        $mform->addElement('float', 'renewalfee', get_string('renewalfee', 'tool_certledger'), ['size' => 8]);
        $mform->setDefault('renewalfee', 0);
        $mform->addHelpButton('renewalfee', 'renewalfee', 'tool_certledger');

        $codes = \core_payment\helper::get_supported_currencies();
        $current = $this->_customdata['currency'] ?? '';
        if ($current !== '' && !in_array($current, $codes, true)) {
            $codes[] = $current;
        }
        $currencies = [];
        foreach ($codes as $code) {
            $currencies[$code] = get_string($code, 'core_currencies');
        }
        \core_collator::asort($currencies);
        $mform->addElement('select', 'feecurrency', get_string('currency'), ['' => get_string('choosedots')] + $currencies);

        $accounts = \core_payment\helper::get_payment_accounts_menu(\core\context\system::instance());
        $label = get_string('paymentaccount', 'payment');
        $mform->addElement('select', 'feeaccountid', $label, [0 => get_string('none')] + $accounts);
        $mform->addHelpButton('feeaccountid', 'feeaccountid', 'tool_certledger');
    }

    /**
     * Fields for terms from European frameworks, folded away as well.
     */
    private function add_frameworks(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'frameworks', get_string('frameworks', 'tool_certledger'));
        $mform->addElement('textarea', 'skills', get_string('skills', 'tool_certledger'), ['rows' => 4, 'cols' => 70]);
        $mform->setType('skills', PARAM_TEXT);
        $mform->addHelpButton('skills', 'skills', 'tool_certledger');
        $levels = range(1, frameworks::EQF_LEVELS);
        $options = [0 => get_string('none')] + array_combine($levels, $levels);
        $mform->addElement('select', 'eqflevel', get_string('eqflevel', 'tool_certledger'), $options);
        $mform->addHelpButton('eqflevel', 'eqflevel', 'tool_certledger');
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
        return $errors + self::check_lifecycle($data) + self::check_fee($data) + self::check_frameworks($data);
    }

    /**
     * Checks the terms from ESCO.
     *
     * @param array $data
     * @return string[] Errors by field
     */
    private static function check_frameworks(array $data): array {
        try {
            $count = count(frameworks::parse($data['skills']));
        } catch (\UnexpectedValueException $e) {
            return ['skills' => get_string('error:skill', 'tool_certledger', s($e->getMessage()))];
        }
        $max = frameworks::MAX_TERMS;
        return $count > $max ? ['skills' => get_string('error:skillcount', 'tool_certledger', $max)] : [];
    }

    /**
     * Checks the fee. There has to be a time in which it can be paid.
     *
     * @param array $data
     * @return string[] Errors by field
     */
    private static function check_fee(array $data): array {
        $fee = (float) $data['renewalfee'];
        if ($fee < 0 || $fee > 999999) {
            return ['renewalfee' => get_string('error:renewalfee', 'tool_certledger')];
        }
        if (!$fee) {
            return [];
        }
        $errors = [];
        if (!$data['validitydays']) {
            $errors['renewalfee'] = get_string('error:neverexpires', 'tool_certledger');
        } else if (!$data['renewaldays'] && !$data['gracedays'] && empty($data['courses'])) {
            $errors['renewalfee'] = get_string('error:feeperiod', 'tool_certledger');
        }
        foreach (['feecurrency', 'feeaccountid'] as $field) {
            if (empty($data[$field])) {
                $errors[$field] = get_string('required');
            }
        }
        return $errors;
    }

    /**
     * Checks the fields for expiry and renewal.
     *
     * @param array $data
     * @return string[] Errors by field
     */
    private static function check_lifecycle(array $data): array {
        $errors = [];
        if ($data['gracedays'] !== min(3650, max(0, $data['gracedays']))) {
            $errors['gracedays'] = get_string('error:gracedays', 'tool_certledger');
        } else if ($data['gracedays'] && !$data['validitydays']) {
            $errors['gracedays'] = get_string('error:neverexpires', 'tool_certledger');
        }
        if ($data['renewaldays'] < 0 || ($data['renewaldays'] && $data['renewaldays'] >= $data['validitydays'])) {
            $errors['renewaldays'] = get_string('error:renewaldays', 'tool_certledger');
        }
        if ($data['resetcourses'] && (!$data['validitydays'] || empty($data['courses']))) {
            $problem = $data['validitydays'] ? 'error:nocourses' : 'error:neverexpires';
            $errors['resetcourses'] = get_string($problem, 'tool_certledger');
        }
        return $errors;
    }
}
