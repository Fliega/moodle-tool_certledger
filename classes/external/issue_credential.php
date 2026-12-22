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
use tool_certledger\local\issuing;
use tool_certledger\local\proctoring;
use tool_certledger\local\recipient_finder;
use tool_certledger\local\sharing;

/**
 * Web service that issues a credential, or asks for approval if the template needs it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_credential extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'templateid' => new external_value(PARAM_INT, 'Id of the credential template'),
            'userfield' => new external_value(PARAM_ALPHA, 'What the user is found by: username, email or idnumber'),
            'uservalue' => new external_value(PARAM_RAW_TRIMMED, 'Value of this field'),
            'proctoringreference' => new external_value(
                PARAM_RAW_TRIMMED,
                'Id of the supervised session in another system',
                VALUE_DEFAULT,
                ''
            ),
            'proctoringhash' => new external_value(
                PARAM_RAW_TRIMMED,
                'SHA-256 of the report on the session, as hexadecimal text',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Issues a credential.
     *
     * @param int $templateid
     * @param string $userfield
     * @param string $uservalue
     * @param string $proctoringreference
     * @param string $proctoringhash
     * @return array
     */
    public static function execute(
        int $templateid,
        string $userfield,
        string $uservalue,
        string $proctoringreference = '',
        string $proctoringhash = '',
    ): array {
        global $DB;
        [
            'templateid' => $templateid,
            'userfield' => $userfield,
            'uservalue' => $uservalue,
            'proctoringreference' => $proctoringreference,
            'proctoringhash' => $proctoringhash,
        ] = self::validate_parameters(self::execute_parameters(), [
            'templateid' => $templateid,
            'userfield' => $userfield,
            'uservalue' => $uservalue,
            'proctoringreference' => $proctoringreference,
            'proctoringhash' => $proctoringhash,
        ]);
        $context = \core\context\system::instance();
        self::validate_context($context);
        require_capability('tool/certledger:issue', $context);

        if (!in_array($userfield, recipient_finder::FIELDS, true)) {
            throw new \invalid_parameter_exception('userfield must be one of: ' . implode(', ', recipient_finder::FIELDS));
        }
        if (!$DB->record_exists('tool_certledger_templates', ['id' => $templateid])) {
            throw new \invalid_parameter_exception('There is no template with this id');
        }
        $user = recipient_finder::find($userfield, $uservalue);
        $details = proctoring::details($proctoringreference, $proctoringhash);
        $outcome = issuing::start($templateid, (int) $user->id, ['source' => 'webservice'], $details);
        $issue = $outcome->issue;
        return [
            'requestid' => (int) ($outcome->request->id ?? 0),
            'id' => (int) ($issue->id ?? 0),
            'code' => $issue->code ?? '',
            'verifyurl' => $issue ? sharing::public_url($issue->code, (int) $issue->tenantid)->out(false) : '',
            'timeissued' => (int) ($issue->timeissued ?? 0),
            'timeexpires' => (int) ($issue->timeexpires ?? 0),
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'requestid' => new external_value(PARAM_INT, 'Id of the request if the credential waits for approval, otherwise 0'),
            'id' => new external_value(PARAM_INT, 'Id of the credential, 0 while it waits'),
            'code' => new external_value(PARAM_ALPHANUM, 'Verification code, empty while it waits'),
            'verifyurl' => new external_value(PARAM_URL, 'Public page of the credential, empty while it waits'),
            'timeissued' => new external_value(PARAM_INT, 'When it was issued, 0 while it waits'),
            'timeexpires' => new external_value(PARAM_INT, 'When it expires, 0 for never'),
        ]);
    }
}
