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

use tool_certledger\external\update_print_order;
use tool_certledger\local\ledger;
use tool_certledger\output\ledger_page;
use tool_certledger\output\my_page;
use tool_certledger\output\prints_page;
use tool_certledger\task\send_print_order;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\print_orders::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\external\update_print_order::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\send_print_order::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\prints_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\print_details::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\print_event::class)]
/**
 * Tests for orders for printed copies.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\integration\print_orders
 * @covers     \tool_certledger\external\update_print_order
 * @covers     \tool_certledger\task\send_print_order
 * @covers     \tool_certledger\output\prints_page
 * @covers     \tool_certledger\output\print_details
 * @covers     \tool_certledger\event\print_event
 */
final class print_orders_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without orders, as an administrator.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Orders a copy.
     *
     * @param \stdClass|null $issue
     * @return \stdClass
     */
    private function order(?\stdClass $issue = null): \stdClass {
        $issue ??= $this->generator->create_credential();
        return print_orders::order((int) $issue->id, 'Ada Lovelace', "12 St James's Square\nLondon", 2);
    }

    /**
     * Current record of an order.
     *
     * @param \stdClass $order
     * @return \stdClass
     */
    private function read(\stdClass $order): \stdClass {
        global $DB;
        return $DB->get_record(print_orders::TABLE, ['id' => $order->id], '*', MUST_EXIST);
    }

    /**
     * An order is sent with the file, and the service reports that it was shipped.
     */
    public function test_order(): void {
        global $DB, $PAGE;
        $connection = $this->generator->create_connection(['way' => 'print', 'name' => 'Printer']);
        $requests = $this->generator->answer_requests();
        $issue = $this->generator->create_credential();
        $sink = $this->redirectEvents();
        $order = $this->order($issue);
        $this->expectOutputRegex('/sent/');
        $this->runAdhocTasks(send_print_order::class);

        $this->assertCount(1, $requests);
        $body = (string) $requests[0]->getBody();
        $data = json_decode($body);
        $this->assertSame('print.ordered', $data->type);
        $this->assertSame([$order->reference, 2, 'Ada Lovelace'], [
            $data->data->reference,
            $data->data->copies,
            $data->data->recipient,
        ]);
        $pdf = base64_decode($data->data->file->content);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(hash('sha256', $pdf), $data->data->file->sha256);
        $id = $requests[0]->getHeaderLine('webhook-id');
        $time = (int) $requests[0]->getHeaderLine('webhook-timestamp');
        $this->assertSame(
            connections::sign($connection, $id, $time, $body),
            $requests[0]->getHeaderLine('webhook-signature')
        );
        $this->assertSame('sent', $this->read($order)->status);
        $this->assertGreaterThan(0, $DB->get_field(connections::TABLE, 'timesent', ['id' => $connection->id]));

        // The service may answer more than once.
        $result = update_print_order::execute($order->reference, 'shipped', 'PARCEL-17');
        $this->assertSame(['status' => 'shipped'], $result);
        update_print_order::execute($order->reference, 'shipped');
        $done = $this->read($order);
        $this->assertSame(['shipped', 'PARCEL-17', null], [$done->status, $done->tracking, $done->address]);
        $events = array_filter($sink->get_events(), fn($event): bool => $event instanceof \tool_certledger\event\print_event);
        $this->assertCount(2, $events);

        $output = $PAGE->get_renderer('core');
        $prints = (new my_page((int) $issue->userid))->export_for_template($output)['credentials'][0]['prints'];
        $this->assertSame('PARCEL-17', $prints[0]['tracking']);
        $row = (new prints_page(0))->export_for_template($output)['orders'][0];
        $this->assertSame([false, ''], [$row['open'], $row['address']]);
        $this->assertNotNull((new ledger_page(0))->export_for_template($output)['issues'][0]['orderurl']);

        $this->expectExceptionMessage(get_string('error:printclosed', 'tool_certledger'));
        update_print_order::execute($order->reference, 'failed');
    }

    /**
     * An order that the service refuses can be sent again under another reference, or cancelled.
     */
    public function test_failed(): void {
        $this->generator->create_connection(['way' => 'print']);
        $this->generator->answer_requests();
        $order = $this->order();
        print_orders::send((int) $order->id);
        print_orders::report($order->reference, 'failed', '', 'The address is incomplete.');
        $failed = $this->read($order);
        $this->assertSame('The address is incomplete.', $failed->problem);
        $this->assertNotNull($failed->address);

        print_orders::retry((int) $order->id);
        $again = $this->read($order);
        $this->assertSame('pending', $again->status);
        $this->assertNotSame($order->reference, $again->reference);
        print_orders::cancel((int) $order->id);
        $this->assertSame(['cancelled', null], [$this->read($order)->status, $this->read($order)->address]);
        $this->assertSame('cancelled', print_orders::send((int) $order->id));
        $this->expectExceptionMessage(get_string('error:printclosed', 'tool_certledger'));
        print_orders::retry((int) $order->id);
    }

    /**
     * If the service cannot be reached, the order waits for the next attempt.
     */
    public function test_unreachable(): void {
        $this->generator->create_connection(['way' => 'print']);
        $this->generator->answer_requests([0, 500]);
        $order = $this->order();
        foreach (['No connection', 'HTTP 500'] as $problem) {
            try {
                print_orders::send((int) $order->id);
                $this->fail('An exception was expected.');
            } catch (delivery_exception $e) {
                $this->assertStringContainsString($problem, $this->read($order)->problem);
            }
        }
        $this->assertSame('sent', print_orders::send((int) $order->id));
        $this->assertNull($this->read($order)->problem);
    }

    /**
     * Copies of a revoked credential are not printed, and an erasure deletes orders.
     */
    public function test_revoked_and_erased(): void {
        global $DB;
        $connection = $this->generator->create_connection(['way' => 'print']);
        $requests = $this->generator->answer_requests();
        $issue = $this->generator->create_credential();
        $order = $this->order($issue);
        ledger::revoke((int) $issue->id, 'error');
        $this->assertSame('cancelled', print_orders::send((int) $order->id));
        $this->assertCount(0, $requests);
        ledger::erase((int) $issue->id);
        $this->assertSame(0, $DB->count_records(print_orders::TABLE));

        $order = $this->order();
        connections::delete((int) $connection->id);
        $this->assertSame(['cancelled', null], [$this->read($order)->status, $this->read($order)->address]);
        $this->expectExceptionMessage(get_string('error:noprint', 'tool_certledger'));
        $this->order();
    }

    /**
     * The service of a tenant comes before the one for all, and switched off services are not used.
     */
    public function test_service(): void {
        $tenantid = $this->generator->create_tenant();
        $this->generator->create_connection(['way' => 'print', 'enabled' => 0]);
        $this->generator->create_connection();
        $this->assertNull(print_orders::service(0));
        $all = $this->generator->create_connection(['way' => 'print']);
        $own = $this->generator->create_connection(['way' => 'print', 'tenantid' => $tenantid]);
        $this->assertEquals($all->id, print_orders::service(0)->id);
        $this->assertEquals($own->id, print_orders::service($tenantid)->id);
        // It gets no files for regulators.
        $this->generator->answer_requests();
        $this->assertSame([], registry::send_all());
    }

    /**
     * Addresses are not kept forever.
     */
    public function test_clean(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->generator->create_connection(['way' => 'print']);
        $this->generator->answer_requests();
        $sent = $this->order();
        print_orders::send((int) $sent->id);
        $waiting = $this->order();
        $clock->bump(89 * DAYSECS);
        print_orders::clean();
        $this->assertNotNull($this->read($sent)->address);
        $clock->bump(2 * DAYSECS);
        print_orders::clean();
        $this->assertNull($this->read($sent)->address);
        // One that could never be sent is given up, so that nobody finds it a year later with an old address.
        $given = $this->read($waiting);
        $this->assertSame(['cancelled', null, $clock->time()], [$given->status, $given->address, (int) $given->timeclosed]);
        $this->assertFalse(print_orders::is_open($given));
        $this->assertSame('cancelled', print_orders::send((int) $waiting->id));
    }

    /**
     * An order that was sent again after a failure gets the full time once more.
     */
    public function test_clean_after_retry(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->generator->create_connection(['way' => 'print']);
        $this->generator->answer_requests();
        $order = $this->order();
        print_orders::send((int) $order->id);
        $clock->bump(60 * DAYSECS);
        print_orders::report($order->reference, 'failed', '', 'Wrong postcode');
        $clock->bump(60 * DAYSECS);
        print_orders::clean();
        // Failed 60 days ago, ordered 120 days ago: it can still be sent again.
        $this->assertTrue(print_orders::is_open($this->read($order)));
        $clock->bump(31 * DAYSECS);
        print_orders::clean();
        $this->assertFalse(print_orders::is_open($this->read($order)));
    }

    /**
     * Reports need the capability, and a reference that exists.
     */
    public function test_report_access(): void {
        try {
            update_print_order::execute(str_repeat('0', 32), 'shipped');
            $this->fail('An exception was expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:printunknown', $e->errorcode);
        }
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        update_print_order::execute(str_repeat('0', 32), 'shipped');
    }
}
