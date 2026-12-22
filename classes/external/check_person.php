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

namespace tool_certledger\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use tool_certledger\local\integration\standing;
use tool_certledger\local\recipient_finder;
use tool_certledger\local\template_manager;

/**
 * Web service for access control: whether a person has a credential from a template that counts now.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_person extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'templateid' => new external_value(PARAM_INT, 'Id of the credential template'),
            'userfield' => new external_value(PARAM_ALPHA, 'What the person is found by: username, email or idnumber'),
            'uservalue' => new external_value(PARAM_RAW_TRIMMED, 'Value of this field'),
        ]);
    }

    /**
     * Checks a person. The answer for someone unknown or suspended is the same as for someone without a credential.
     *
     * @param int $templateid
     * @param string $userfield
     * @param string $uservalue
     * @return array
     */
    public static function execute(int $templateid, string $userfield, string $uservalue): array {
        global $DB;
        [
            'templateid' => $templateid,
            'userfield' => $userfield,
            'uservalue' => $uservalue,
        ] = self::validate_parameters(self::execute_parameters(), [
            'templateid' => $templateid,
            'userfield' => $userfield,
            'uservalue' => $uservalue,
        ]);
        $context = \core\context\system::instance();
        self::validate_context($context);
        require_capability('tool/certledger:checkaccess', $context);

        if (!in_array($userfield, recipient_finder::FIELDS, true)) {
            throw new \invalid_parameter_exception('userfield must be one of: ' . implode(', ', recipient_finder::FIELDS));
        }
        // A wrong id is a mistake in the setup of the gate. It should not look like a person without a credential.
        if (!$DB->record_exists(template_manager::TABLE, ['id' => $templateid])) {
            throw new \invalid_parameter_exception('There is no template with this id');
        }
        try {
            $userid = (int) recipient_finder::find($userfield, $uservalue)->id;
        } catch (\moodle_exception $e) {
            if (!in_array($e->errorcode, ['error:usernotfound', 'error:userinactive'], true)) {
                throw $e;
            }
            return standing_result::export(standing::of_credential(null));
        }
        return standing_result::export(standing::of_person($templateid, $userid));
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return standing_result::describe();
    }
}
