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
use tool_certledger\local\approval\requests;
use tool_certledger\local\credits\account;
use tool_certledger\local\document;
use tool_certledger\local\ledger;
use tool_certledger\local\pin;
use tool_certledger\local\sharing;
use tool_certledger\local\signing\export;
use tool_certledger\local\template_manager;
use tool_certledger\local\vault;
use tool_certledger\local\verifier;
use tool_certledger\local\wallet\wallets;

/**
 * The credentials of the person who is logged in.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class my_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param int $userid
     */
    public function __construct(
        /** @var int */
        private readonly int $userid,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $issues = $DB->get_records(ledger::TABLE, ['userid' => $this->userid], 'timeissued DESC, id DESC');
        return [
            'credentials' => array_values(array_map(self::card(...), $issues)),
            'hascredentials' => (bool) $issues,
            'years' => self::years($this->userid),
            'pinurl' => (new \moodle_url('/admin/tool/certledger/my.php'))->out(false),
            'credentialurl' => (new \moodle_url('/admin/tool/certledger/credential.php'))->out(false),
            'sesskey' => sesskey(),
            'requests' => $this->requests(),
            'external' => $this->external(),
            'externalurl' => (new \moodle_url('/admin/tool/certledger/external.php'))->out(false),
            'canaddexternal' => has_capability(
                'tool/certledger:addexternal',
                \core\context\system::instance(),
                $this->userid
            ),
        ];
    }

    /**
     * Credits by year.
     *
     * @param int $userid
     * @return string[][]
     */
    private static function years(int $userid): array {
        $years = [];
        foreach (account::of_user($userid) as $label => $credits) {
            $years[] = ['label' => (string) $label, 'credits' => format_float($credits, 2, true, true)];
        }
        return $years;
    }

    /**
     * Credentials that wait for approval or were refused. Who decided, and why, is not shown.
     *
     * @return array[]
     */
    private function requests(): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(['pending', 'rejected'], SQL_PARAMS_NAMED);
        $sql = "SELECT r.id, r.status, r.timecreated, t.name
                  FROM {" . requests::TABLE . "} r
                  JOIN {" . template_manager::TABLE . "} t ON t.id = r.templateid
                 WHERE r.userid = :userid AND r.status $insql
              ORDER BY r.id DESC";
        return array_values(array_map(fn(\stdClass $request): array => [
            'name' => format_string($request->name, true, ['escape' => false]),
            'date' => userdate($request->timecreated, get_string('strftimedate', 'langconfig')),
            'status' => status_badge::export($request->status),
        ], $DB->get_records_sql($sql, $params + ['userid' => $this->userid])));
    }

    /**
     * Credentials from other issuers.
     *
     * @return array[]
     */
    private function external(): array {
        global $DB;
        $records = $DB->get_records(vault::TABLE, ['userid' => $this->userid], 'timeissued DESC, id DESC');
        return array_values(array_map(fn(\stdClass $record): array => external_details::export($record) + [
            'candelete' => vault::can_delete($record),
        ], $records));
    }

    /**
     * One credential. It can be shared as long as it is valid and the public may check it.
     *
     * @param \stdClass $issue
     * @return array
     */
    private static function card(\stdClass $issue): array {
        if (!verifier::is_intact($issue)) {
            return ['id' => (int) $issue->id, 'damaged' => true, 'status' => status_badge::export('damaged')];
        }
        $payload = json_decode($issue->payload);
        $date = get_string('strftimedate', 'langconfig');
        $status = ledger::status($issue);
        $public = (bool) get_config('tool_certledger', 'publicverify');
        $share = $public && $status === 'active';
        $linkedin = $share && get_config('tool_certledger', 'linkedin');
        return [
            'id' => (int) $issue->id,
            'damaged' => false,
            'status' => status_badge::export($status),
            'name' => format_string($payload->template->name, true, ['escape' => false]),
            'description' => $payload->template->description,
            'issued' => userdate($issue->timeissued, $date),
            'expires' => $issue->timeexpires ? userdate($issue->timeexpires, $date) : get_string('never'),
            'graceuntil' => $status === 'grace' ? userdate($issue->graceuntil, $date) : null,
            'credits' => (float) $payload->template->credits > 0
                ? format_float((float) $payload->template->credits, 2, true, true) : null,
            'reason' => $status === 'revoked' ? get_string('reason:' . $issue->revocationreason, 'tool_certledger') : null,
            'verifyurl' => $public ? sharing::public_url($issue->code, (int) $issue->tenantid)->out(false) : null,
            'documenturl' => document::url($issue),
            'share' => $share,
            'pin' => $public && pin::is_enabled() ? pin::get($issue) : null,
            'signed' => export::is_available($issue),
            'walleturl' => wallets::any() && wallets::accept($issue)
                ? (new \moodle_url('/admin/tool/certledger/wallet.php', ['id' => $issue->id]))->out(false) : null,
            'renewal' => renewal_offer::export($issue),
            'prints' => print_details::of_credential((int) $issue->id),
            'linkedinurl' => $linkedin ? sharing::linkedin_url($issue)->out(false) : null,
        ];
    }
}
