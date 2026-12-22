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

namespace tool_certledger\local\alerts;

use tool_certledger\local\anchors;
use tool_certledger\local\chain;
use tool_certledger\local\integration\connections;
use tool_certledger\local\ledger;
use tool_certledger\local\tenant\quota;
use tool_certledger\output\alerts_page;
use tool_certledger\task\check_ledger;
use tool_certledger\task\watch_ledger;

#[\PHPUnit\Framework\Attributes\CoversClass(alerts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifier::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(watch::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(alerts_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(check_ledger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(watch_ledger::class)]
/**
 * Tests for alerts.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\alerts\alerts
 * @covers     \tool_certledger\local\alerts\notifier
 * @covers     \tool_certledger\local\alerts\watch
 * @covers     \tool_certledger\output\alerts_page
 * @covers     \tool_certledger\task\check_ledger
 * @covers     \tool_certledger\task\watch_ledger
 */
final class watch_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /** @var \frozen_clock */
    private \frozen_clock $clock;

    /**
     * Every test starts without alerts.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->clock = $this->mock_clock_with_frozen();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->expectOutputRegex('/.*/');
    }

    /**
     * Runs a task and returns the messages.
     *
     * @param \core\task\scheduled_task $task
     * @return string[] Texts by recipient
     */
    private function run_task(\core\task\scheduled_task $task): array {
        $sink = $this->redirectMessages();
        $task->execute();
        $messages = array_column($sink->get_messages(), 'fullmessage', 'useridto');
        $sink->close();
        return $messages;
    }

    /**
     * Alerts that are open.
     *
     * @return string[] Kinds
     */
    private function open(): array {
        global $DB;
        return array_values($DB->get_records_menu(alerts::TABLE, ['timeclosed' => 0], 'id', 'id, kind'));
    }

    /**
     * Someone who issues many credentials is reported once, and not to themselves.
     */
    public function test_volume(): void {
        global $DB;
        set_config('alertvolume', 2, 'tool_certledger');
        $manager = $this->generator->create_approver();
        $other = $this->generator->create_approver();
        $templateid = $this->generator->create_template();
        $this->setUser($manager);
        // The first run looks only at what comes later.
        $this->assertSame([], $this->run_task(new watch_ledger()));

        $this->clock->bump(60);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->clock->bump(50 * MINSECS);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame([], $this->run_task(new watch_ledger()));
        // More than an hour after the first one.
        $this->clock->bump(11 * MINSECS);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertSame([], $this->run_task(new watch_ledger()));

        $this->clock->bump(60);
        $this->generator->create_credential(['templateid' => $templateid]);
        $messages = $this->run_task(new watch_ledger());
        $this->assertEqualsCanonicalizing([$other->id, get_admin()->id], array_keys($messages));
        $this->assertStringContainsString(fullname($manager) . ' issued 3 credentials', $messages[$other->id]);
        $this->assertSame([], $this->run_task(new watch_ledger()));
        $this->assertSame(['issued'], $this->open());

        $alert = $DB->get_record(alerts::TABLE, []);
        try {
            alerts::close((int) $alert->id);
            $this->fail('No exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:ownalert', $e->errorcode);
        }
        $this->setUser($other);
        alerts::close((int) $alert->id);
        $this->assertSame([], $this->open());
        $this->assertEquals($other->id, $DB->get_field(alerts::TABLE, 'closedby', []));
        // What was looked at before does not open it again.
        $this->clock->bump(60);
        $this->assertSame([], $this->run_task(new watch_ledger()));
        $this->assertSame([], $this->open());
    }

    /**
     * Credentials that the site issues by itself do not count, revoked ones do.
     */
    public function test_volume_of_the_site(): void {
        set_config('alertvolume', 1, 'tool_certledger');
        $issues = [$this->generator->create_credential(), $this->generator->create_credential()];
        watch::run();
        $this->clock->bump(60);
        $this->generator->create_credential();
        $this->generator->create_credential();
        $this->assertSame([], watch::run());

        $this->setUser($this->generator->create_approver());
        array_map(fn(\stdClass $issue) => ledger::revoke((int) $issue->id, 'error'), $issues);
        $this->clock->bump(60);
        $this->assertSame(['revoked'], array_column(watch::run(), 'kind'));
        set_config('alertvolume', 0, 'tool_certledger');
        $this->clock->bump(60);
        $this->assertSame([], watch::run());
    }

    /**
     * Alerts on a low quota, a broken connection and a certificate close when the problem is solved.
     */
    public function test_problems(): void {
        global $DB;
        $tenantid = $this->generator->create_tenant(['name' => 'Example Academy']);
        quota::change($tenantid, true, 9);
        $connection = $this->generator->create_connection();
        $DB->set_field(connections::TABLE, 'lasterror', '503', ['id' => $connection->id]);
        $this->generator->sign_documents($this->generator->create_p12('Example Academy', ['days' => 20]));
        $new = watch::run();
        $this->assertEqualsCanonicalizing(['quota', 'connection', 'certificate'], array_column($new, 'kind'));
        $texts = implode("\n", array_map(alerts::text(...), $new));
        $this->assertStringContainsString('"Example Academy" has few prepaid credentials left: 9', $texts);
        $this->assertStringContainsString('"HR system" does not work', $texts);
        $this->assertStringContainsString('expires on ', $texts);
        $this->assertSame([], watch::run());

        quota::change($tenantid, true, 1);
        $DB->set_field(connections::TABLE, 'lasterror', null, ['id' => $connection->id]);
        $this->generator->sign_documents();
        $this->assertSame([], watch::run());
        $this->assertSame([], $this->open());

        set_config('p12file', '/nowhere.p12', 'tool_certledger');
        $this->assertSame(['certificatebroken'], array_column(watch::run(), 'kind'));
    }

    /**
     * A payment that has to be returned.
     */
    public function test_refund(): void {
        global $DB;
        $issue = $this->generator->create_credential(['templateid' => $this->generator->create_paid_template()]);
        $this->setUser((int) $issue->userid);
        $this->clock->bump(90 * DAYSECS);
        $this->generator->pay_renewal($issue);
        $DB->set_field('tool_certledger_payments', 'status', 'surplus', []);
        $this->assertSame(['refund'], array_column(watch::run(), 'kind'));
        $DB->set_field('tool_certledger_payments', 'status', 'refunded', []);
        watch::run();
        $this->assertSame([], $this->open());
    }

    /**
     * The daily check gets a time stamp, and reports damage instead.
     */
    public function test_check_ledger(): void {
        global $DB;
        $this->generator->use_time_stamps();
        // The certificate is valid from the real time on.
        $this->clock->bump(60);
        set_config('anchorledger', 1, 'tool_certledger');
        $issue = $this->generator->create_credential();
        $this->assertSame([], $this->run_task(new check_ledger()));
        $this->assertSame(1, $DB->count_records(anchors::TABLE));
        $this->assertEquals($this->clock->time(), get_config('tool_certledger', 'ledgerchecked'));

        $this->generator->create_credential();
        $DB->set_field(ledger::TABLE, 'timeexpires', 4000000000, ['id' => $issue->id]);
        $messages = $this->run_task(new check_ledger());
        $this->assertStringContainsString("Credential {$issue->id}: does not match", $messages[get_admin()->id]);
        $this->assertSame(1, $DB->count_records(anchors::TABLE));
        $this->assertSame(['ledger'], $this->open());

        $DB->set_field(ledger::TABLE, 'timeexpires', $issue->timeexpires, ['id' => $issue->id]);
        set_config('tsaurl', 'http://192.0.2.1/tsa', 'tool_certledger');
        $this->generator->answer_requests([500]);
        $this->run_task(new check_ledger());
        $this->assertSame(['anchor'], $this->open());
    }

    /**
     * The page shows open alerts first, and no button at those about oneself.
     */
    public function test_page(): void {
        global $PAGE;
        $manager = $this->generator->create_approver();
        $this->setUser($manager);
        alerts::raise('issued', $manager->id, ['count' => 200], (int) $manager->id);
        $other = alerts::raise('revoked', '2', ['count' => 300], 2);
        alerts::raise('quota', '1', ['tenant' => 'Example Academy', 'left' => 1]);
        alerts::settle('quota');
        $data = (new alerts_page(0))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame([true, false, false], array_column($data['alerts'], 'canclose'));
        $this->assertSame([true, true, false], array_column($data['alerts'], 'open'));
        $this->assertStringContainsString('300', $data['alerts'][0]['text']);
        alerts::close((int) $other->id);
        $data = (new alerts_page(0))->export_for_template($PAGE->get_renderer('core'));
        $this->assertContains(fullname($manager), array_column($data['alerts'], 'closedby'));
        $this->assertNull($data['checked']);
    }

    /**
     * The chain is not touched by alerts.
     */
    public function test_ledger_stays(): void {
        $this->generator->create_credential();
        $head = chain::head();
        watch::run();
        watch::check_ledger();
        $this->assertEquals($head, chain::head());
    }
}
