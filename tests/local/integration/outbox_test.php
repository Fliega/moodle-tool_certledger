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

use tool_certledger\local\chain;
use tool_certledger\local\ledger;
use tool_certledger\task\send_webhooks;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\outbox::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\transport::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\send_webhooks::class)]
/**
 * Tests for webhooks.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\integration\outbox
 * @covers     \tool_certledger\local\integration\message
 * @covers     \tool_certledger\local\integration\transport
 * @covers     \tool_certledger\task\send_webhooks
 */
final class outbox_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without connections.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Runs the task.
     */
    private function run_task(): void {
        $this->expectOutputRegex('/Messages sent/');
        (new send_webhooks())->execute();
    }

    /**
     * Content of a request.
     *
     * @param \Psr\Http\Message\RequestInterface $request
     * @return array
     */
    private function decode(\Psr\Http\Message\RequestInterface $request): array {
        return json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * A message is signed as in Standard Webhooks and contains no name.
     */
    public function test_issued(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace', 'idnumber' => 'P-1']);
        $connection = $this->generator->create_connection(['token' => 'T-1']);
        $templateid = $this->generator->create_template(['validitydays' => 10]);
        $issue = $this->generator->create_credential(['userid' => $user->id, 'templateid' => $templateid]);
        $requests = $this->generator->answer_requests();
        $clock->bump(60);
        $this->run_task();
        $this->run_task();

        $this->assertCount(1, $requests);
        $request = $requests[0];
        $this->assertSame('https://192.0.2.1/hook', (string) $request->getUri());
        $this->assertSame('Bearer T-1', $request->getHeaderLine('Authorization'));
        $this->assertSame('1800000060', $request->getHeaderLine('webhook-timestamp'));
        // Calculated here again, as a receiver would do it.
        $secret = connections::secret($connection);
        $this->assertMatchesRegularExpression('~^whsec_[A-Za-z0-9+/]{43}=$~D', $secret);
        $signed = $request->getHeaderLine('webhook-id') . '.1800000060.' . $request->getBody();
        $expected = base64_encode(hash_hmac('sha256', $signed, base64_decode(substr($secret, 6)), true));
        $this->assertSame("v1,{$expected}", $request->getHeaderLine('webhook-signature'));

        $message = $this->decode($request);
        $this->assertSame('credential.issued', $message['type']);
        $this->assertSame('2027-01-15T08:00:00Z', $message['timestamp']);
        $this->assertSame($issue->code, $message['data']['code']);
        $this->assertSame('active', $message['data']['status']);
        $this->assertTrue($message['data']['granted']);
        $this->assertSame('2027-01-25T08:00:00Z', $message['data']['expires']);
        $this->assertNull($message['data']['revoked']);
        $person = ['id' => (int) $user->id, 'idnumber' => 'P-1', 'granted' => true];
        $this->assertSame($person, $message['data']['person']);
        $this->assertStringNotContainsString('Lovelace', (string) $request->getBody());
    }

    /**
     * Name and email address are sent if this is switched on. After erasure, there is no person.
     */
    public function test_personal(): void {
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $this->generator->create_connection(['personal' => 1]);
        $issue = $this->generator->create_credential(['userid' => $user->id]);
        $requests = $this->generator->answer_requests();
        $this->run_task();
        $person = $this->decode($requests[0])['data']['person'];
        $this->assertSame(['Ada Lovelace', $user->email], [$person['name'], $person['email']]);

        ledger::erase($issue->id);
        $this->run_task();
        $message = $this->decode($requests[1]);
        $this->assertSame('credential.erased', $message['type']);
        $this->assertNull($message['data']['person']);
        $this->assertStringNotContainsString('Lovelace', (string) $requests[1]->getBody());
    }

    /**
     * A message that comes late has the current status.
     */
    public function test_current_status(): void {
        $this->generator->create_connection();
        $issue = $this->generator->create_credential();
        ledger::revoke($issue->id, 'fraud', 'Secret note');
        $requests = $this->generator->answer_requests();
        $this->run_task();
        $this->assertSame('credential.issued', $this->decode($requests[0])['type']);
        $this->assertSame('credential.revoked', $this->decode($requests[1])['type']);
        foreach ($requests as $request) {
            $data = $this->decode($request)['data'];
            $this->assertSame(['revoked', false, 'fraud'], [$data['status'], $data['granted'], $data['reason']]);
            $this->assertFalse($data['person']['granted']);
            $this->assertStringNotContainsString('Secret note', (string) $request->getBody());
        }
    }

    /**
     * Only webhooks that are switched on and want the issuer are told.
     */
    public function test_filter(): void {
        global $DB;
        $tenantid = $this->generator->create_tenant();
        $all = $this->generator->create_connection();
        $site = $this->generator->create_connection(['tenantid' => 0]);
        $tenant = $this->generator->create_connection(['tenantid' => $tenantid]);
        $this->generator->create_connection(['enabled' => 0]);
        $this->generator->create_connection(['way' => 'upload']);
        $this->generator->create_credential();
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $this->generator->create_credential(['templateid' => $templateid]);
        $told = $DB->get_fieldset_select(outbox::TABLE, 'connectionid', '1 = 1');
        $this->assertEqualsCanonicalizing([$all->id, $site->id, $all->id, $tenant->id], $told);
    }

    /**
     * If a change is rolled back, nobody is told about it.
     */
    public function test_rollback(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->generator->create_connection();
        $templateid = $this->generator->create_template();
        $user = $this->getDataGenerator()->create_user();
        try {
            chain::exclusive(function () use ($DB, $templateid, $user): void {
                ledger::add($DB->get_record('tool_certledger_templates', ['id' => $templateid]), $user, ['source' => 'csv'], []);
                throw new \coding_exception('Stop');
            });
            $this->fail('No exception');
        } catch (\coding_exception $e) {
            $this->assertSame(0, $DB->count_records(outbox::TABLE));
        }
    }

    /**
     * Expiry and the end of the grace period are noticed once, also after cron has not run for some time.
     */
    public function test_expiry(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $grace = $this->generator->create_template(['validitydays' => 10, 'gracedays' => 5]);
        $this->generator->create_credential(['templateid' => $grace]);
        $this->generator->create_credential(['templateid' => $this->generator->create_template(['validitydays' => 12])]);
        $this->generator->create_credential();
        $this->generator->create_connection();
        $requests = $this->generator->answer_requests();
        $types = function () use ($requests): array {
            $this->run_task();
            $types = array_map(fn($request): string => $this->decode($request)['type'], $requests->getArrayCopy());
            $requests->exchangeArray([]);
            return $types;
        };
        $this->assertSame([], $types());
        $clock->bump(10 * DAYSECS - 1);
        $this->assertSame([], $types());
        $clock->bump(1);
        $this->assertSame(['credential.grace'], $types());
        $this->assertSame([], $types());
        $clock->bump(30 * DAYSECS);
        $this->assertSame(['credential.expired', 'credential.expired'], $types());
        $this->assertSame([], $types());
    }

    /**
     * When an old credential expires, the message says that the person has a newer one.
     */
    public function test_expiry_after_renewal(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $templateid = $this->generator->create_template(['validitydays' => 10, 'renewaldays' => 5]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $clock->bump(6 * DAYSECS);
        $this->generator->create_credential(['templateid' => $templateid, 'userid' => $issue->userid]);
        $this->generator->create_connection();
        $requests = $this->generator->answer_requests();
        $this->run_task();
        $clock->bump(5 * DAYSECS);
        $this->run_task();
        $data = $this->decode($requests[0])['data'];
        $this->assertSame(['expired', false, true], [$data['status'], $data['granted'], $data['person']['granted']]);
    }

    /**
     * After failures, a message is sent again with the same id, less and less often, and given up at last.
     */
    public function test_retry(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1800000000);
        $connection = $this->generator->create_connection();
        $this->generator->create_credential();
        $requests = $this->generator->answer_requests(array_fill(0, 10, 400));
        $this->run_task();
        $delivery = $DB->get_record(outbox::TABLE, []);
        $this->assertSame('HTTP 400 Bad Request', $delivery->lasterror);
        $this->run_task();
        $this->assertCount(1, $requests);
        while (($delivery = $DB->get_record(outbox::TABLE, []))->status === 'pending') {
            $clock->set_to((int) $delivery->nextattempt);
            $this->run_task();
        }
        $this->assertSame('failed', $delivery->status);
        $this->assertCount(10, $requests);
        $this->assertGreaterThan(3 * DAYSECS, $delivery->timeclosed - $delivery->timecreated);

        outbox::retry((int) $connection->id);
        $this->run_task();
        $delivery = $DB->get_record(outbox::TABLE, []);
        $this->assertSame(['delivered', null], [$delivery->status, $delivery->lasterror]);
        $ids = array_map(fn($request): string => $request->getHeaderLine('webhook-id'), $requests->getArrayCopy());
        $this->assertCount(1, array_unique($ids));

        $clock->bump(31 * DAYSECS);
        $this->run_task();
        $this->assertSame(0, $DB->count_records(outbox::TABLE));
    }

    /**
     * What an answer means for the other messages to the same system.
     *
     * @return array
     */
    public static function answer_provider(): array {
        return [
            'message refused' => [400, 3],
            'redirect' => [302, 3],
            'server error' => [500, 1],
            'too many requests' => [429, 1],
            'no connection' => [0, 1],
        ];
    }

    /**
     * If a system cannot be reached, the others still get their messages. Redirects are not followed.
     *
     * @dataProvider answer_provider
     * @param int $status Of the first answer
     * @param int $expected Requests to the first system
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('answer_provider')]
    public function test_failures(int $status, int $expected): void {
        global $DB;
        $this->generator->create_connection();
        $second = $this->generator->create_connection(['url' => 'https://192.0.2.3/hook']);
        for ($i = 0; $i < 3; $i++) {
            $this->generator->create_credential();
        }
        $requests = $this->generator->answer_requests([$status]);
        $this->run_task();
        $hosts = array_map(fn($request): string => $request->getUri()->getHost(), $requests->getArrayCopy());
        $this->assertSame(['192.0.2.1' => $expected, '192.0.2.3' => 3], array_count_values($hosts));
        $params = ['connectionid' => $second->id, 'status' => 'delivered'];
        $this->assertSame(3, $DB->count_records(outbox::TABLE, $params));
    }

    /**
     * The security settings of the site apply.
     */
    public function test_blocked_address(): void {
        global $DB;
        set_config('curlsecurityblockedhosts', '192.0.2.0/24');
        $connection = $this->generator->create_connection();
        $requests = $this->generator->answer_requests();
        $this->generator->create_credential();
        $this->run_task();
        $this->assertDebuggingCalled();
        $this->assertCount(0, $requests);
        $this->assertNotEmpty($DB->get_field(outbox::TABLE, 'lasterror', []));
        try {
            outbox::test($connection);
            $this->fail('Sent');
        } catch (delivery_exception $e) {
            $this->assertDebuggingCalled();
            $this->assertTrue($e->unreachable);
        }
    }

    /**
     * The test message contains no credential.
     */
    public function test_test(): void {
        $requests = $this->generator->answer_requests();
        outbox::test($this->generator->create_connection());
        $this->assertSame('connection.test', $this->decode($requests[0])['type']);
    }
}
