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

use tool_certledger\local\vault;

/**
 * Details of an external credential, for its holder and for reviewers.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class external_details {
    /**
     * Data for a template.
     *
     * @param \stdClass $record
     * @return array
     */
    public static function export(\stdClass $record): array {
        $date = get_string('strftimedate', 'langconfig');
        return [
            'id' => (int) $record->id,
            'name' => $record->name,
            'issuer' => $record->issuer,
            'reference' => (string) $record->reference,
            'issued' => userdate($record->timeissued, $date),
            'expires' => $record->timeexpires ? userdate($record->timeexpires, $date) : get_string('never'),
            'status' => status_badge::export(vault::is_intact($record) ? vault::status($record) : 'damaged'),
            'message' => (string) $record->message,
            'fileurl' => vault::file_url((int) $record->id),
        ];
    }
}
