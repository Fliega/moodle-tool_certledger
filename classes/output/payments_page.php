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
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\verifier;

/**
 * Payments for renewals, for staff.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class payments_page implements \core\output\renderable, \core\output\templatable {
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
        $sql = "SELECT r.*, i.payload, p.amount, p.currency, p.gateway
                  FROM {" . renewal_fee::TABLE . "} r
                  JOIN {" . ledger::TABLE . "} i ON i.id = r.issueid
             LEFT JOIN {payments} p ON p.id = r.paymentid
              ORDER BY r.id DESC";
        $payments = $DB->get_records_sql($sql, null, $page * self::PER_PAGE, self::PER_PAGE);
        $url = new \moodle_url('/admin/tool/certledger/payments.php');
        return [
            'payments' => array_values(array_map(self::row(...), $payments)),
            'haspayments' => (bool) $payments,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'paging' => $output->render(new \core\output\paging_bar(
                $DB->count_records(renewal_fee::TABLE),
                $page,
                self::PER_PAGE,
                $url
            )),
        ];
    }

    /**
     * One payment.
     *
     * @param \stdClass $payment
     * @return array
     */
    private static function row(\stdClass $payment): array {
        $name = json_decode($payment->payload)->template->name;
        return [
            'id' => (int) $payment->id,
            'paymentid' => (int) $payment->paymentid,
            'recipient' => verifier::claims((int) $payment->issueid)['recipientname'] ?? '',
            'name' => format_string($name, true, ['escape' => false]),
            'amount' => $payment->currency
                ? \core_payment\helper::get_cost_as_string((float) $payment->amount, $payment->currency) : '',
            'date' => userdate($payment->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'status' => status_badge::export($payment->status),
            'problem' => (string) $payment->problem,
            'canrefund' => in_array($payment->status, ['pending', 'surplus'], true),
        ];
    }
}
