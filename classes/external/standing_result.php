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

use core_external\external_single_structure;
use core_external\external_value;
use tool_certledger\local\integration\standing;

/**
 * Answer of the web services for access control.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class standing_result {
    /**
     * Values of the answer. No names, a gate does not need them.
     *
     * @param standing $standing
     * @return array
     */
    public static function export(standing $standing): array {
        return [
            'granted' => $standing->granted(),
            'status' => $standing->status,
            'code' => $standing->issue->code ?? '',
            'templateid' => (int) ($standing->issue->templateid ?? 0),
            'validuntil' => $standing->until(),
        ];
    }

    /**
     * Description of the answer.
     *
     * @return external_single_structure
     */
    public static function describe(): external_single_structure {
        return new external_single_structure([
            'granted' => new external_value(PARAM_BOOL, 'Whether the credential counts now: valid or in its grace period'),
            'status' => new external_value(PARAM_ALPHA, 'active, grace, expired, revoked, damaged, or none if there is none'),
            'code' => new external_value(PARAM_ALPHANUM, 'Verification code, empty if there is no credential'),
            'templateid' => new external_value(PARAM_INT, 'Id of the credential template, 0 if there is no credential'),
            'validuntil' => new external_value(
                PARAM_INT,
                'When it stops to count, including the grace period. 0 if it never expires or is not granted'
            ),
        ]);
    }
}
