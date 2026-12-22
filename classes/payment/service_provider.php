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

namespace tool_certledger\payment;

use core_payment\local\entities\payable;
use tool_certledger\local\ledger;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\template_manager;

/**
 * Tells the payment subsystem of Moodle what the renewal of a credential costs, and takes note of payments.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service_provider implements \core_payment\local\callback\service_provider {
    /**
     * What has to be paid. Gateways ask this again before they take the money, so nobody pays twice or too late.
     *
     * @param string $paymentarea
     * @param int $itemid The credential to renew
     * @return payable
     * @throws \moodle_exception
     */
    public static function get_payable(string $paymentarea, int $itemid): payable {
        global $DB, $USER;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $itemid], '*', MUST_EXIST);
        $template = $DB->get_record(template_manager::TABLE, ['id' => $issue->templateid], '*', MUST_EXIST);
        // A payment service that calls back is not logged in.
        $stranger = isloggedin() && (int) $USER->id !== (int) $issue->userid;
        if ($paymentarea !== renewal_fee::AREA || $stranger || renewal_fee::obstacle($issue, $template)) {
            throw new \moodle_exception('error:notpayable', 'tool_certledger');
        }
        return new payable((float) $template->renewalfee, $template->feecurrency, (int) $template->feeaccountid);
    }

    /**
     * Where to go after the payment.
     *
     * @param string $paymentarea
     * @param int $itemid
     * @return \moodle_url
     */
    public static function get_success_url(string $paymentarea, int $itemid): \moodle_url {
        return new \moodle_url('/admin/tool/certledger/my.php');
    }

    /**
     * Takes note of a payment. The credential goes to its holder, whoever has paid.
     *
     * @param string $paymentarea
     * @param int $itemid
     * @param int $paymentid
     * @param int $userid Who has paid
     * @return bool
     */
    public static function deliver_order(string $paymentarea, int $itemid, int $paymentid, int $userid): bool {
        renewal_fee::deliver($itemid, $paymentid);
        return true;
    }
}
