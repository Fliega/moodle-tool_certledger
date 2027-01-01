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

namespace tool_certledger\local\integration;

use tool_certledger\event\print_ordered;
use tool_certledger\event\print_updated;
use tool_certledger\local\document;
use tool_certledger\local\ledger;
use tool_certledger\task\send_print_order;

/**
 * Orders for printed copies.
 *
 * An order goes to a print service with the print file and the postal address. The service knows it by a random reference, with
 * which it reports later what has become of it. The address is deleted as soon as it is no longer needed.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class print_orders {
    /** @var string */
    public const TABLE = 'tool_certledger_prints';

    /** @var int Most copies in an order */
    public const MAX_COPIES = 20;

    /** @var string[] What a print service can report */
    public const REPORTS = ['shipped', 'failed'];

    /** @var int Seconds to wait for the print service */
    private const TIMEOUT = 60;

    /** @var int How long the address of a failed order is kept for another attempt */
    private const KEEP = 90 * DAYSECS;

    /**
     * The print service for the credentials of a tenant. One of its own comes before one for all issuers.
     *
     * @param int $tenantid 0 for the site itself
     * @return \stdClass|null
     */
    public static function service(int $tenantid): ?\stdClass {
        global $DB;
        $select = 'way = :way AND enabled = 1 AND (tenantid IS NULL OR tenantid = :tenantid)';
        $params = ['way' => connections::PRINT, 'tenantid' => $tenantid];
        $services = $DB->get_records_select(connections::TABLE, $select, $params, 'id');
        foreach ($services as $service) {
            if ($service->tenantid !== null) {
                return $service;
            }
        }
        return reset($services) ?: null;
    }

    /**
     * Whether a printed copy of a credential can be ordered.
     *
     * @param \stdClass $issue
     * @return bool
     */
    public static function is_available(\stdClass $issue): bool {
        return $issue->userid && in_array(ledger::status($issue), ['active', 'grace'], true)
            && self::service((int) $issue->tenantid);
    }

    /**
     * Orders copies. They are sent to the print service by cron.
     *
     * @param int $issueid
     * @param string $name Name on the parcel
     * @param string $address Postal address with country
     * @param int $copies
     * @return \stdClass The new record
     * @throws \moodle_exception
     */
    public static function order(int $issueid, string $name, string $address, int $copies): \stdClass {
        global $DB;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        if (!self::is_available($issue)) {
            throw new \moodle_exception('error:noprint', 'tool_certledger');
        }
        if ($copies < 1 || $copies > self::MAX_COPIES || trim($name) === '' || trim($address) === '') {
            throw new \coding_exception('Incomplete order');
        }
        $order = (object) [
            'issueid' => $issueid,
            'connectionid' => self::service((int) $issue->tenantid)->id,
            'reference' => self::make_reference(),
            'copies' => $copies,
            'recipient' => trim($name),
            'address' => trim($address),
            'status' => 'pending',
            'timecreated' => \core\di::get(\core\clock::class)->time(),
            'timeclosed' => 0,
        ];
        $order->id = $DB->insert_record(self::TABLE, $order);
        send_print_order::queue((int) $order->id);
        print_ordered::create_from_order($order, $issue)->trigger();
        return $order;
    }

    /**
     * Sends an order to the print service.
     *
     * @param int $orderid
     * @return string Status after that
     * @throws \Throwable If it has to be tried again
     */
    public static function send(int $orderid): string {
        global $DB;
        $order = $DB->get_record(self::TABLE, ['id' => $orderid]);
        if (!$order || $order->status !== 'pending') {
            return $order->status ?? 'erased';
        }
        $issue = $DB->get_record(ledger::TABLE, ['id' => $order->issueid], '*', MUST_EXIST);
        $connection = $DB->get_record(connections::TABLE, ['id' => $order->connectionid]);
        if (!$connection || ledger::status($issue) === 'revoked') {
            self::close($order, $issue, 'cancelled');
            return 'cancelled';
        }
        try {
            if (!$connection->enabled) {
                throw new delivery_exception(get_string('connectionoff', 'tool_certledger'));
            }
            $body = message::print_order($order, $issue, document::print_file((int) $issue->id));
            transport::post($connection, "print_{$order->reference}", $body, 'application/json', self::TIMEOUT);
        } catch (\Throwable $e) {
            $reason = $e instanceof delivery_exception ? $e->reason : $e->getMessage();
            $DB->set_field(self::TABLE, 'problem', $reason, ['id' => $orderid]);
            throw $e;
        }
        // The service may have been so fast that its report is already there.
        $DB->set_field_select(self::TABLE, 'status', 'sent', "id = ? AND status = 'pending'", [$orderid]);
        $DB->set_field(self::TABLE, 'problem', null, ['id' => $orderid]);
        $now = \core\di::get(\core\clock::class)->time();
        $DB->set_field(connections::TABLE, 'timesent', $now, ['id' => $connection->id]);
        return 'sent';
    }

    /**
     * Takes note of what a print service reports. Reporting the same again changes nothing.
     *
     * @param string $reference
     * @param string $status One of REPORTS
     * @param string $tracking Number or address to follow the parcel
     * @param string $problem Why it failed
     * @throws \moodle_exception
     */
    public static function report(string $reference, string $status, string $tracking = '', string $problem = ''): void {
        global $DB;
        $order = $DB->get_record(self::TABLE, ['reference' => $reference]);
        if (!$order || !in_array($status, self::REPORTS, true)) {
            throw new \moodle_exception('error:printunknown', 'tool_certledger');
        }
        if ($order->status === $status) {
            return;
        }
        if (!in_array($order->status, ['pending', 'sent'], true)) {
            throw new \moodle_exception('error:printclosed', 'tool_certledger');
        }
        $order->tracking = $tracking === '' ? null : $tracking;
        $order->problem = $problem === '' ? null : $problem;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $order->issueid], '*', MUST_EXIST);
        self::close($order, $issue, $status);
    }

    /**
     * Sends an order again that has failed or still waits.
     *
     * @param int $orderid
     * @throws \moodle_exception
     */
    public static function retry(int $orderid): void {
        global $DB;
        $order = self::open_order($orderid);
        if ($order->status === 'failed') {
            // With the old reference, the service would take it for the order it has already refused.
            $DB->update_record(self::TABLE, (object) [
                'id' => $orderid,
                'reference' => self::make_reference(),
                'status' => 'pending',
                'problem' => null,
                'timeclosed' => 0,
            ]);
        }
        send_print_order::queue($orderid);
    }

    /**
     * Cancels an order that has failed or was not sent yet.
     *
     * @param int $orderid
     * @throws \moodle_exception
     */
    public static function cancel(int $orderid): void {
        global $DB;
        $order = self::open_order($orderid);
        $issue = $DB->get_record(ledger::TABLE, ['id' => $order->issueid], '*', MUST_EXIST);
        self::close($order, $issue, 'cancelled');
    }

    /**
     * Whether an order can be cancelled or sent again.
     *
     * @param \stdClass $order
     * @return bool
     */
    public static function is_open(\stdClass $order): bool {
        return in_array($order->status, ['pending', 'failed'], true) && (string) $order->address !== '';
    }

    /**
     * Deletes the orders for a credential.
     *
     * @param int $issueid
     */
    public static function erase(int $issueid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['issueid' => $issueid]);
    }

    /**
     * Ends the orders that wait for a print service that is being deleted.
     *
     * @param int $connectionid
     */
    public static function abandon(int $connectionid): void {
        global $DB;
        $select = "connectionid = ? AND status IN ('pending', 'failed')";
        foreach ($DB->get_fieldset_select(self::TABLE, 'id', $select, [$connectionid]) as $orderid) {
            $DB->update_record(self::TABLE, (object) [
                'id' => $orderid,
                'status' => 'cancelled',
                'address' => null,
                'timeclosed' => \core\di::get(\core\clock::class)->time(),
            ]);
        }
    }

    /**
     * Deletes the addresses of orders that nobody has sent again, or on which the print service has not reported for a long time.
     *
     * Orders that could not be sent for just as long are cancelled.
     */
    public static function clean(): void {
        global $DB;
        $before = \core\di::get(\core\clock::class)->time() - self::KEEP;
        $select = "status IN ('sent', 'failed') AND address IS NOT NULL AND timecreated < ? AND timeclosed < ?";
        $DB->set_field_select(self::TABLE, 'address', null, $select, [$before, $before]);
        foreach ($DB->get_records_select(self::TABLE, "status = 'pending' AND timecreated < ?", [$before], 'id') as $order) {
            $issue = $DB->get_record(ledger::TABLE, ['id' => $order->issueid], '*', MUST_EXIST);
            self::close($order, $issue, 'cancelled');
        }
    }

    /**
     * An order that can still be changed.
     *
     * @param int $orderid
     * @return \stdClass
     * @throws \moodle_exception
     */
    private static function open_order(int $orderid): \stdClass {
        global $DB;
        $order = $DB->get_record(self::TABLE, ['id' => $orderid], '*', MUST_EXIST);
        if (!self::is_open($order)) {
            throw new \moodle_exception('error:printclosed', 'tool_certledger');
        }
        return $order;
    }

    /**
     * Ends an order. Only after a failure, the address is kept for another attempt.
     *
     * @param \stdClass $order
     * @param \stdClass $issue
     * @param string $status
     */
    private static function close(\stdClass $order, \stdClass $issue, string $status): void {
        global $DB;
        $order->status = $status;
        $order->timeclosed = \core\di::get(\core\clock::class)->time();
        if ($status !== 'failed') {
            $order->address = null;
        }
        $DB->update_record(self::TABLE, $order);
        print_updated::create_from_order($order, $issue)->trigger();
    }

    /**
     * Makes a reference that nobody can guess.
     *
     * @return string
     */
    private static function make_reference(): string {
        return bin2hex(random_bytes(16));
    }
}
