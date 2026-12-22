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

use tool_certledger\local\chain;

/**
 * Someone approved or rejected a request at one stage.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_signed extends request_event {
    /**
     * Creates the event for a decision.
     *
     * @param \stdClass $request
     * @param string $decision approved or rejected
     * @param int $stage
     * @return self
     */
    public static function create_from_decision(\stdClass $request, string $decision, int $stage): self {
        $properties = self::properties($request);
        $properties['userid'] = chain::actor();
        $properties['other'] += ['decision' => $decision, 'stage' => $stage];
        return self::create($properties);
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event:request_signed', 'tool_certledger');
    }

    /**
     * What happened, for the logs.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' decided on the request with id '$this->objectid' "
            . "at stage {$this->other['stage']}: {$this->other['decision']}.";
    }
}
