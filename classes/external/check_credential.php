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
use tool_certledger\local\verifier;

/**
 * Web service for access control: whether a credential counts now.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_credential extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'code' => new external_value(PARAM_RAW_TRIMMED, 'Verification code, or the address from the QR code'),
        ]);
    }

    /**
     * Checks a credential.
     *
     * @param string $code
     * @return array
     */
    public static function execute(string $code): array {
        ['code' => $code] = self::validate_parameters(self::execute_parameters(), ['code' => $code]);
        $context = \core\context\system::instance();
        self::validate_context($context);
        require_capability('tool/certledger:checkaccess', $context);

        if (preg_match('/[?&]code=([0-9a-f]{32})(?:[&#]|$)/iD', $code, $match)) {
            $code = $match[1];
        }
        return standing_result::export(standing::of_credential(verifier::find($code)));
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
