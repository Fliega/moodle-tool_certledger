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

namespace tool_certledger\local;

use tool_certledger\local\approval\requests;
use tool_certledger\local\approval\stages;

/**
 * The way to a credential, whoever wants it issued: at once, or after approval if the template asks for it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issuing {
    /**
     * Issues a credential or asks for approval.
     *
     * @param int $templateid
     * @param int $userid
     * @param array $origin Goes into the chain: source is manual, completion, payment, csv or webservice. No personal details
     * @param string[] $details More personal details by name, see proctoring::details(). Grades are added here
     * @return outcome
     * @throws \moodle_exception
     */
    public static function start(
        int $templateid,
        int $userid,
        array $origin = ['source' => 'manual'],
        array $details = [],
    ): outcome {
        $details += grades::details($templateid, $userid);
        if (stages::roles($templateid)) {
            return new outcome(null, requests::create($templateid, $userid, $origin, $details));
        }
        return new outcome(ledger::issue($templateid, $userid, $origin, $details));
    }

    /**
     * Why someone cannot get a credential from a template at the moment.
     *
     * @param int $templateid
     * @param int $userid
     * @return string|null Identifier of a message, null if nothing is in the way
     */
    public static function obstacle(int $templateid, int $userid): ?string {
        if (ledger::has_valid($templateid, $userid)) {
            return 'error:alreadyissued';
        }
        return requests::is_waiting($templateid, $userid) ? 'error:alreadyrequested' : null;
    }
}
