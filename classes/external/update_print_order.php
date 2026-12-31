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
use tool_certledger\local\integration\print_orders;

/**
 * Lets a print service report what has become of an order.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_print_order extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        // Texts of the service are stored as they come and escaped where they are shown.
        return new external_function_parameters([
            'reference' => new external_value(PARAM_ALPHANUM, 'Reference of the order'),
            'status' => new external_value(PARAM_ALPHA, 'shipped or failed'),
            'tracking' => new external_value(PARAM_RAW, 'Number or address to follow the parcel', VALUE_DEFAULT, ''),
            'problem' => new external_value(PARAM_RAW, 'Why it failed', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Takes note of the report.
     *
     * @param string $reference
     * @param string $status
     * @param string $tracking
     * @param string $problem
     * @return array
     */
    public static function execute(string $reference, string $status, string $tracking = '', string $problem = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'reference' => $reference,
            'status' => $status,
            'tracking' => $tracking,
            'problem' => $problem,
        ]);
        $context = \core\context\system::instance();
        self::validate_context($context);
        require_capability('tool/certledger:updateprints', $context);

        print_orders::report(
            $params['reference'],
            $params['status'],
            \core_text::substr($params['tracking'], 0, 255),
            \core_text::substr($params['problem'], 0, 1000)
        );
        return ['status' => $params['status']];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'Status of the order now'),
        ]);
    }
}
