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
use tool_certledger\local\document;
use tool_certledger\local\grades;
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\ledger;
use tool_certledger\local\verifier;

/**
 * The list of issued credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ledger_page implements \core\output\renderable, \core\output\templatable {
    /** @var int */
    private const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param int $page Page of the list, from 0
     */
    public function __construct(
        /** @var int */
        private readonly int $page,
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
        $page = max(0, $this->page);
        $context = \core\context\system::instance();
        $canrevoke = has_capability('tool/certledger:revoke', $context);
        $canhold = has_capability('tool/certledger:legalhold', $context);
        $canprint = has_capability('tool/certledger:orderprints', $context);
        $issues = $DB->get_records(ledger::TABLE, null, 'id DESC', '*', $page * self::PER_PAGE, self::PER_PAGE);
        $total = $DB->count_records(ledger::TABLE);
        $requests = $issues ? $DB->get_records_list(requests::TABLE, 'issueid', array_keys($issues), '', 'issueid, id') : [];
        return [
            'issues' => array_values(array_map(fn(\stdClass $issue): array => self::row(
                $issue,
                $canrevoke,
                (int) ($requests[$issue->id]->id ?? 0)
            ) + self::hold($issue, $canhold) + ['orderurl' => $canprint ? self::order_url($issue) : null], $issues)),
            'hasissues' => (bool) $issues,
            'paging' => $output->render(new \core\output\paging_bar(
                $total,
                $page,
                self::PER_PAGE,
                new \moodle_url('/admin/tool/certledger/index.php')
            )),
        ];
    }

    /**
     * Legal hold of a credential. There is nothing left to keep after erasure.
     *
     * @param \stdClass $issue
     * @param bool $canhold
     * @return array
     */
    private static function hold(\stdClass $issue, bool $canhold): array {
        return [
            'held' => (bool) $issue->legalhold,
            'holdurl' => $canhold && $issue->userid
                ? (new \moodle_url('/admin/tool/certledger/hold.php', ['id' => $issue->id]))->out(false) : null,
        ];
    }

    /**
     * Where to order printed copies.
     *
     * @param \stdClass $issue
     * @return string|null Null if there is no print service or the credential does not count any more
     */
    private static function order_url(\stdClass $issue): ?string {
        return print_orders::is_available($issue)
            ? (new \moodle_url('/admin/tool/certledger/print.php', ['id' => $issue->id]))->out(false) : null;
    }

    /**
     * One credential.
     *
     * @param \stdClass $issue
     * @param bool $canrevoke
     * @param int $requestid Request that led to the credential, 0 if it needed no approval
     * @return array
     */
    private static function row(\stdClass $issue, bool $canrevoke, int $requestid): array {
        $payload = json_decode($issue->payload);
        $date = get_string('strftimedate', 'langconfig');
        $claims = verifier::claims((int) $issue->id);
        return [
            'name' => format_string($payload->template->name, true, ['escape' => false]),
            'recipient' => $claims['recipientname'] ?? get_string('erased', 'tool_certledger'),
            'grades' => grades::text($claims),
            'proctoring' => $claims['proctoringreference'] ?? null,
            'issued' => userdate($issue->timeissued, $date),
            'expires' => $issue->timeexpires ? userdate($issue->timeexpires, $date) : get_string('never'),
            'status' => status_badge::export(ledger::status($issue)),
            'verifyurl' => (new \moodle_url('/admin/tool/certledger/verify.php', ['code' => $issue->code]))->out(false),
            'documenturl' => document::url($issue),
            'printurl' => document::url($issue, ['print' => 1]),
            'approvalurl' => $requestid
                ? (new \moodle_url('/admin/tool/certledger/approval.php', ['id' => $requestid]))->out(false) : null,
            'revokeurl' => $canrevoke && $issue->status !== 'revoked'
                ? (new \moodle_url('/admin/tool/certledger/revoke.php', ['id' => $issue->id]))->out(false) : null,
        ];
    }
}
