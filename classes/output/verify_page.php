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

use core\output\renderer_base;
use tool_certledger\local\ledger;
use tool_certledger\local\verifier;

/**
 * The public result of a check.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param string $code Empty if nothing was entered yet
     */
    public function __construct(
        /** @var string */
        private readonly string $code,
    ) {
    }

    /**
     * Data for the template. Contains only what the public may see.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $issue = verifier::find($this->code);
        return [
            'actionurl' => (new \moodle_url('/admin/tool/certledger/verify.php'))->out(false),
            'code' => $this->code,
            'notfound' => $this->code !== '' && !$issue,
            'result' => $issue ? self::result($issue) : null,
        ];
    }

    /**
     * Details of a credential. A record that was changed shows no details, as none of them can be trusted.
     *
     * @param \stdClass $issue
     * @return array
     */
    private static function result(\stdClass $issue): array {
        if (!verifier::is_intact($issue)) {
            return ['damaged' => true, 'status' => status_badge::export('damaged')];
        }
        $payload = json_decode($issue->payload);
        $date = get_string('strftimedate', 'langconfig');
        $name = verifier::claims((int) $issue->id)['recipientname'] ?? get_string('erased', 'tool_certledger');
        $revoked = $issue->status === 'revoked';
        return [
            'damaged' => false,
            'status' => status_badge::export(ledger::status($issue)),
            'name' => format_string($payload->template->name, true, ['escape' => false]),
            'description' => $payload->template->description,
            'recipient' => get_config('tool_certledger', 'showname') ? $name : null,
            'issuer' => format_string($payload->issuer->name, true, ['escape' => false]),
            'issued' => userdate($issue->timeissued, $date),
            'expires' => $issue->timeexpires ? userdate($issue->timeexpires, $date) : get_string('never'),
            'credits' => (float) $payload->template->credits > 0
                ? format_float((float) $payload->template->credits, 2, true, true) : null,
            'revokedon' => $revoked ? userdate($issue->timerevoked, $date) : null,
            'reason' => $revoked ? get_string('reason:' . $issue->revocationreason, 'tool_certledger') : null,
        ];
    }
}
