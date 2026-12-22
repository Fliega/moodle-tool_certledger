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

use tool_certledger\local\design_store;
use tool_certledger\local\tenant\domain;
use tool_certledger\local\tenant\tenants;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a tenant.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tenant_form extends \moodleform {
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
        $mform->addHelpButton('name', 'tenantname', 'tool_certledger');

        $mform->addElement('text', 'url', get_string('tenanturl', 'tool_certledger'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('url', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('url', 'tenanturl', 'tool_certledger');

        $mform->addElement('filemanager', 'logo', get_string('logo', 'tool_certledger'), null, tenants::LOGO_OPTIONS);
        $mform->addHelpButton('logo', 'logo', 'tool_certledger');

        $mform->addElement('text', 'color', get_string('color', 'tool_certledger'), ['size' => 7, 'maxlength' => 7]);
        $mform->setType('color', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('color', 'tenantcolor', 'tool_certledger');

        $mform->addElement('text', 'domain', get_string('domain', 'tool_certledger'), ['size' => 50, 'maxlength' => 253]);
        $mform->setType('domain', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('domain', 'domain', 'tool_certledger');

        $this->add_action_buttons();
    }

    /**
     * Checks addresses, colour and logo.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $url = $data['url'];
        if ($url !== '' && (!preg_match('~^https?://~i', $url) || clean_param($url, PARAM_URL) !== $url)) {
            $errors['url'] = get_string('error:tenanturl', 'tool_certledger');
        }
        if ($data['color'] !== '' && !preg_match('/^#[0-9a-f]{6}$/iD', $data['color'])) {
            $errors['color'] = get_string('error:tenantcolor', 'tool_certledger');
        }
        foreach (design_store::draft_images((int) $data['logo']) as $name => $image) {
            if (!design_store::is_image($image)) {
                $errors['logo'] = get_string('error:image', 'tool_certledger', $name);
            }
        }
        if ($problem = $this->domain_problem(domain::clean($data['domain']))) {
            $errors['domain'] = get_string($problem, 'tool_certledger');
        }
        return $errors;
    }

    /**
     * What is wrong with a domain. One that is already in use is not checked again.
     *
     * @param string $domain
     * @return string|null Identifier of a message
     */
    private function domain_problem(string $domain): ?string {
        if ($domain === '' || $domain === $this->_customdata['domain']) {
            return null;
        }
        if (!domain::is_valid($domain)) {
            return 'error:domain';
        }
        return domain::leads_here($domain) ? null : 'error:domainelsewhere';
    }
}
