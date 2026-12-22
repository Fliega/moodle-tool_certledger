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

use tool_certledger\local\ledger;
use tool_certledger\local\pin;
use tool_certledger\local\tenant\tenants;
use tool_certledger\local\verifier;

/**
 * What the public sees of a credential.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credential_result {
    /**
     * Details of a credential. A record that was changed shows no details, as none of them can be trusted.
     *
     * @param \stdClass $issue
     * @param string|null $pin PIN that shows the name, null if none was entered
     * @return array
     */
    public static function export(\stdClass $issue, ?string $pin = null): array {
        if (!verifier::is_intact($issue)) {
            return ['damaged' => true, 'status' => status_badge::export('damaged')];
        }
        $payload = json_decode($issue->payload);
        $date = get_string('strftimedate', 'langconfig');
        $status = ledger::status($issue);
        $revoked = $status === 'revoked';
        return self::recipient($issue, $pin) + [
            'actionurl' => (new \moodle_url('/admin/tool/certledger/verify.php'))->out(false),
            'code' => $issue->code,
            'damaged' => false,
            'brand' => tenants::brand((int) $issue->tenantid),
            'status' => status_badge::export($status),
            'name' => format_string($payload->template->name, true, ['escape' => false]),
            'description' => $payload->template->description,
            'issuer' => format_string($payload->issuer->name, true, ['escape' => false]),
            'issued' => userdate($issue->timeissued, $date),
            'expires' => $issue->timeexpires ? userdate($issue->timeexpires, $date) : get_string('never'),
            'graceuntil' => $status === 'grace' ? userdate($issue->graceuntil, $date) : null,
            'credits' => (float) $payload->template->credits > 0
                ? format_float((float) $payload->template->credits, 2, true, true) : null,
            'skills' => array_map(fn(\stdClass $term): array => (array) $term, $payload->template->skills ?? []),
            'hasskills' => !empty($payload->template->skills),
            'eqf' => ($payload->template->eqf ?? 0) ?: null,
            'revokedon' => $revoked ? userdate($issue->timerevoked, $date) : null,
            'reason' => $revoked ? get_string('reason:' . $issue->revocationreason, 'tool_certledger') : null,
        ];
    }

    /**
     * The name of the recipient, or the way to see it.
     *
     * @param \stdClass $issue
     * @param string|null $pin
     * @return array
     */
    private static function recipient(\stdClass $issue, ?string $pin): array {
        $name = verifier::claims((int) $issue->id)['recipientname'] ?? null;
        $hidden = ['recipient' => null, 'askpin' => false, 'pinproblem' => null];
        if (!get_config('tool_certledger', 'showname')) {
            return $hidden;
        }
        $shown = ['recipient' => $name ?? get_string('erased', 'tool_certledger')] + $hidden;
        if ($name === null || !pin::is_enabled()) {
            return $shown;
        }
        $check = $pin === null ? null : pin::check((int) $issue->id, $pin);
        if ($check === 'ok') {
            return $shown;
        }
        return [
            'askpin' => true,
            'pinproblem' => $check ? get_string("pin{$check}", 'tool_certledger', pin::PAUSE / MINSECS) : null,
        ] + $hidden;
    }
}
