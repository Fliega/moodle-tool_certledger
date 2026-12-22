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

use tool_certledger\local\integration\connections;
use tool_certledger\local\tenant\tenants;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a connection to another system.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_form extends \moodleform {
    /** @var int Choice for all issuers; the site itself is 0 */
    public const ALL_ISSUERS = -1;

    /**
     * Fields of the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $connection = $this->_customdata['connection'];
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('name'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255);

        $mform->addElement('select', 'way', get_string('way', 'tool_certledger'), self::ways($connection->way ?? ''));
        $mform->addHelpButton('way', 'way', 'tool_certledger');
        if ($connection) {
            $mform->hardFreeze('way');
        }

        if (($connection->way ?? '') !== connections::PROGRAM) {
            $this->add_address($connection);
        }

        $options = [self::ALL_ISSUERS => get_string('allissuers', 'tool_certledger')]
            + [0 => get_string('siteitself', 'tool_certledger')] + tenants::menu();
        $mform->addElement('select', 'tenantid', get_string('connectionissuer', 'tool_certledger'), $options);

        if (($connection->way ?? connections::WEBHOOK) === connections::WEBHOOK) {
            $mform->addElement('advcheckbox', 'personal', get_string('personal', 'tool_certledger'));
            $mform->addHelpButton('personal', 'personal', 'tool_certledger');
            $mform->hideIf('personal', 'way', 'neq', connections::WEBHOOK);
        }
        if (!$connection) {
            $mform->addElement('advcheckbox', 'backlog', get_string('backlog', 'tool_certledger'));
            $mform->addHelpButton('backlog', 'backlog', 'tool_certledger');
            $mform->hideIf('backlog', 'way', 'eq', connections::WEBHOOK);
            $mform->hideIf('backlog', 'way', 'eq', connections::PRINT);
        }
        $mform->addElement('advcheckbox', 'enabled', get_string('connectionenabled', 'tool_certledger'));
        $mform->setDefault('enabled', 1);
        $mform->addHelpButton('enabled', 'connectionenabled', 'tool_certledger');

        $this->add_action_buttons();
    }

    /**
     * Fields for the address and access to it.
     *
     * @param \stdClass|null $connection
     */
    private function add_address(?\stdClass $connection): void {
        $mform = $this->_form;
        $mform->addElement('text', 'url', get_string('connectionurl', 'tool_certledger'), ['size' => 50, 'maxlength' => 1000]);
        $mform->setType('url', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('url', 'connectionurl', 'tool_certledger');
        $mform->addElement('passwordunmask', 'token', get_string('token', 'tool_certledger'), ['size' => 50]);
        $mform->setType('token', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('token', 'token', 'tool_certledger');
        if ((string) ($connection->token ?? '') !== '') {
            $mform->addElement('advcheckbox', 'removetoken', get_string('removetoken', 'tool_certledger'));
        }
        if (!$connection) {
            $mform->hideIf('url', 'way', 'eq', connections::PROGRAM);
            $mform->hideIf('token', 'way', 'eq', connections::PROGRAM);
        }
    }

    /**
     * Ways to send data. The program can be chosen only if an administrator has set one up.
     *
     * @param string $current Way of the connection, empty for a new one
     * @return string[]
     */
    private static function ways(string $current): array {
        $ways = [connections::WEBHOOK, connections::UPLOAD, connections::PRINT];
        if ($current === connections::PROGRAM || (string) get_config('tool_certledger', 'exportcommand') !== '') {
            $ways[] = connections::PROGRAM;
        }
        $names = array_map(fn(string $way): string => get_string("way:{$way}", 'tool_certledger'), $ways);
        return array_combine($ways, $names);
    }

    /**
     * Checks the address. Personal details may be sent there, so it has to be encrypted.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $way = $this->_customdata['connection']->way ?? $data['way'];
        $url = $data['url'] ?? '';
        if ($way !== connections::PROGRAM && (!preg_match('~^https://~i', $url) || clean_param($url, PARAM_URL) !== $url)) {
            $errors['url'] = get_string('error:connectionurl', 'tool_certledger');
        }
        // It becomes part of a header.
        if (preg_match('/[^\x21-\x7e]/', $data['token'] ?? '')) {
            $errors['token'] = get_string('error:token', 'tool_certledger');
        }
        return $errors;
    }
}
