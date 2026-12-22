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

namespace tool_certledger\local\lifecycle;

use tool_certledger\event\renewal_paid;
use tool_certledger\event\renewal_refunded;
use tool_certledger\local\approval\requests;
use tool_certledger\local\completion_rule;
use tool_certledger\local\issuing;
use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;
use tool_certledger\local\tenant\quota;

/**
 * The fee for renewing a credential.
 *
 * A payment belongs to the credential that is renewed. It is used up by the next credential for the same person from the same
 * template, whichever way that one is issued. If the template has courses, both are needed: payment and completion.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renewal_fee {
    /** @var string */
    public const TABLE = 'tool_certledger_payments';

    /** @var string Payment area; the item is the credential that is renewed */
    public const AREA = 'renewal';

    /**
     * Whether renewing credentials from a template costs something.
     *
     * @param \stdClass $template
     * @return bool
     */
    public static function applies(\stdClass $template): bool {
        return (float) $template->renewalfee > 0;
    }

    /**
     * The fee for people.
     *
     * @param \stdClass $template
     * @return string
     */
    public static function cost(\stdClass $template): string {
        return \core_payment\helper::get_cost_as_string((float) $template->renewalfee, (string) $template->feecurrency);
    }

    /**
     * Whether someone has to pay before the next credential is issued automatically. The first one is free, and so is the next
     * one after a revocation.
     *
     * @param int $templateid
     * @param int $userid
     * @return bool
     */
    public static function is_owed(int $templateid, int $userid): bool {
        global $DB;
        $template = $DB->get_record(template_manager::TABLE, ['id' => $templateid], 'id, renewalfee', MUST_EXIST);
        if (!self::applies($template)) {
            return false;
        }
        $select = "templateid = ? AND userid = ? AND status = 'active' AND timeexpires > 0";
        $issues = $DB->get_records_select(ledger::TABLE, $select, [$templateid, $userid], 'id DESC', 'id', 0, 1);
        return $issues && !self::payment((int) reset($issues)->id);
    }

    /**
     * The payment for a credential that was not used yet.
     *
     * @param int $issueid
     * @return \stdClass|null
     */
    public static function payment(int $issueid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['issueid' => $issueid, 'status' => 'pending']) ?: null;
    }

    /**
     * Why the renewal of a credential cannot be paid now.
     *
     * @param \stdClass $issue
     * @param \stdClass $template
     * @return string|null none, paid, replaced, waiting, early, late or quota; null if it can be paid
     */
    public static function obstacle(\stdClass $issue, \stdClass $template): ?string {
        if (!self::applies($template) || $template->archived || !$issue->userid || !self::expires($issue)) {
            return 'none';
        }
        if (self::payment((int) $issue->id)) {
            return 'paid';
        }
        if (self::is_replaced($issue)) {
            return 'replaced';
        }
        if (requests::is_waiting((int) $template->id, (int) $issue->userid)) {
            return 'waiting';
        }
        // Nobody should pay for what cannot be issued.
        return self::outside_period($issue, $template) ?? (quota::left((int) $template->id) === 0 ? 'quota' : null);
    }

    /**
     * Takes note of a payment and renews the credential if nothing else is missing. This never fails, as the money is gone.
     *
     * @param int $issueid
     * @param int $paymentid
     */
    public static function deliver(int $issueid, int $paymentid): void {
        global $DB;
        if ($DB->record_exists(self::TABLE, ['paymentid' => $paymentid])) {
            return;
        }
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        $id = $DB->insert_record(self::TABLE, (object) [
            'issueid' => $issueid,
            'paymentid' => $paymentid,
            'status' => 'pending',
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
        // Someone may have paid in two windows, or got a new credential in the meantime.
        $earlier = $DB->record_exists_select(self::TABLE, "issueid = ? AND status = 'pending' AND id < ?", [$issueid, $id]);
        if ($earlier || self::is_replaced($issue)) {
            $DB->set_field(self::TABLE, 'status', 'surplus', ['id' => $id]);
        }
        renewal_paid::create_from_issue($issue)->trigger();
        self::settle($issueid);
    }

    /**
     * Renews a credential that was paid for, if nothing else is missing.
     *
     * @param int $issueid
     * @return bool Whether a credential was issued or approval was asked for
     */
    public static function settle(int $issueid): bool {
        global $DB;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        $payment = self::payment($issueid);
        if (!$payment || !$issue->userid) {
            return false;
        }
        $problem = null;
        $renewed = false;
        try {
            $renewed = self::renew($issue, $payment);
        } catch (\Throwable $e) {
            $problem = $e->getMessage();
        }
        $DB->set_field(self::TABLE, 'problem', $problem, ['id' => $payment->id]);
        return $renewed;
    }

    /**
     * Tries again to renew what was paid for.
     *
     * @return int Number of credentials that were renewed or wait for approval now
     */
    public static function retry(): int {
        global $DB;
        $ids = $DB->get_fieldset_select(self::TABLE, 'issueid', "status = 'pending'");
        return count(array_filter(array_map('intval', $ids), self::settle(...)));
    }

    /**
     * Uses up the payment of a person when a credential is issued. Call this in the transaction that issues it.
     *
     * @param int $templateid
     * @param int $userid
     */
    public static function spend(int $templateid, int $userid): void {
        global $DB;
        $sql = "UPDATE {tool_certledger_payments}
                   SET status = 'renewed', problem = NULL
                 WHERE status = 'pending' AND issueid IN (
                       SELECT i.id FROM {tool_certledger_issues} i WHERE i.templateid = :templateid AND i.userid = :userid)";
        $DB->execute($sql, ['templateid' => $templateid, 'userid' => $userid]);
    }

    /**
     * Notes that someone got the money back. The money itself is returned with the payment service.
     *
     * @param int $id
     * @throws \moodle_exception If the payment was used
     */
    public static function refund(int $id): void {
        global $DB;
        $payment = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (!in_array($payment->status, ['pending', 'surplus'], true)) {
            throw new \moodle_exception('error:paymentused', 'tool_certledger');
        }
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'status' => 'refunded', 'problem' => null]);
        $issue = $DB->get_record(ledger::TABLE, ['id' => $payment->issueid], '*', MUST_EXIST);
        renewal_refunded::create_from_issue($issue)->trigger();
    }

    /**
     * Deletes the payments for a credential, including what Moodle and the payment services stored about them.
     *
     * @param int $issueid
     */
    public static function erase(int $issueid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['issueid' => $issueid]);
        \core_payment\privacy\provider::delete_data_for_payment_sql(
            'SELECT p.id FROM {payments} p WHERE p.component = :component AND p.paymentarea = :area AND p.itemid = :issueid',
            ['component' => 'tool_certledger', 'area' => self::AREA, 'issueid' => $issueid]
        );
    }

    /**
     * Issues the next credential or asks for approval.
     *
     * @param \stdClass $issue
     * @param \stdClass $payment
     * @return bool
     */
    private static function renew(\stdClass $issue, \stdClass $payment): bool {
        global $DB;
        $templateid = (int) $issue->templateid;
        $userid = (int) $issue->userid;
        if (completion_rule::courses($templateid)) {
            return (bool) completion_rule::apply($templateid, $userid);
        }
        $select = "templateid = ? AND userid = ? AND status = 'rejected' AND timecreated >= ?";
        $refused = $DB->record_exists_select(requests::TABLE, $select, [$templateid, $userid, $payment->timecreated]);
        if ($refused || issuing::obstacle($templateid, $userid)) {
            return false;
        }
        issuing::start($templateid, $userid, ['source' => 'payment']);
        return true;
    }

    /**
     * Whether a credential is one that has to be renewed at all.
     *
     * @param \stdClass $issue
     * @return bool
     */
    private static function expires(\stdClass $issue): bool {
        return $issue->status === 'active' && $issue->timeexpires > 0;
    }

    /**
     * Whether there is a newer credential.
     *
     * @param \stdClass $issue
     * @return bool
     */
    private static function is_replaced(\stdClass $issue): bool {
        global $DB;
        $select = "templateid = ? AND userid = ? AND status = 'active' AND id > ?";
        return $DB->record_exists_select(ledger::TABLE, $select, [$issue->templateid, $issue->userid, $issue->id]);
    }

    /**
     * Whether it is too early or too late to pay. Without courses, payment is all that is needed, so it must not bring back a
     * credential that ended long ago.
     *
     * @param \stdClass $issue
     * @param \stdClass $template
     * @return string|null early, late, or null if the time is right
     */
    private static function outside_period(\stdClass $issue, \stdClass $template): ?string {
        $now = \core\di::get(\core\clock::class)->time();
        if (renewal::starts($issue, $template) > $now) {
            return 'early';
        }
        $late = max($issue->timeexpires, $issue->graceuntil) <= $now;
        return $late && !completion_rule::courses((int) $template->id) ? 'late' : null;
    }
}
