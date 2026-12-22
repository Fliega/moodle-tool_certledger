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

namespace tool_certledger\event;

/**
 * A list of credentials was sent to a regulator.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_sent extends connection_event {
    /** @var string */
    protected const CRUD = 'r';

    /**
     * Creates the event.
     *
     * @param int $connectionid
     * @param int $from First entry of the ledger
     * @param int $to Last entry of the ledger
     * @param int $count Number of credentials
     * @return self
     */
    public static function create_from_file(int $connectionid, int $from, int $to, int $count): self {
        return self::create([
            'context' => \core\context\system::instance(),
            'objectid' => $connectionid,
            'other' => ['from' => $from, 'to' => $to, 'count' => $count],
        ]);
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event:report_sent', 'tool_certledger');
    }

    /**
     * What happened, for the logs.
     *
     * @return string
     */
    public function get_description(): string {
        return "{$this->other['count']} credentials (entries {$this->other['from']} to {$this->other['to']} of the ledger) were "
            . "sent to the connection with id '$this->objectid'.";
    }
}
