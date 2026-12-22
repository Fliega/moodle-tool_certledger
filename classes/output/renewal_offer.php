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

namespace tool_certledger\output;

use tool_certledger\local\completion_rule;
use tool_certledger\local\lifecycle\renewal;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\template_manager;

/**
 * What a holder sees about the paid renewal of a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renewal_offer {
    /**
     * Text, and a button if the renewal can be paid now.
     *
     * @param \stdClass $issue
     * @return array|null Null if there is nothing to say
     */
    public static function export(\stdClass $issue): ?array {
        global $DB;
        $template = $DB->get_record(template_manager::TABLE, ['id' => $issue->templateid], '*', MUST_EXIST);
        $obstacle = renewal_fee::obstacle($issue, $template);
        if ($obstacle === 'paid') {
            return ['text' => get_string('renewalpaid', 'tool_certledger')];
        }
        if ($obstacle && $obstacle !== 'early') {
            return null;
        }
        $a = [
            'cost' => renewal_fee::cost($template),
            'date' => userdate(renewal::starts($issue, $template), get_string('strftimedate', 'langconfig')),
        ];
        if ($obstacle) {
            return ['text' => get_string('renewalearly', 'tool_certledger', $a)];
        }
        if (!\core_payment\helper::get_available_gateways('tool_certledger', renewal_fee::AREA, (int) $issue->id)) {
            return ['text' => get_string('renewalnogateway', 'tool_certledger')];
        }
        $courses = (bool) completion_rule::courses((int) $template->id);
        $name = format_string($template->name, true, ['escape' => false]);
        return [
            'text' => get_string($courses ? 'renewalpaycourses' : 'renewalpay', 'tool_certledger', $a),
            'pay' => [
                'issueid' => (int) $issue->id,
                'area' => renewal_fee::AREA,
                'cost' => $a['cost'],
                'description' => get_string('renewalof', 'tool_certledger', $name),
                'successurl' => \core_payment\helper::get_success_url(
                    'tool_certledger',
                    renewal_fee::AREA,
                    (int) $issue->id
                )->out(false),
            ],
        ];
    }
}
