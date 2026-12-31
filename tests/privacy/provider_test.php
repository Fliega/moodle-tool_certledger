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

namespace tool_certledger\privacy;

use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use tool_certledger\local\alerts\alerts;
use tool_certledger\local\approval\requests;
use tool_certledger\local\document;
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\ledger;
use tool_certledger\local\lifecycle\hold;
use tool_certledger\local\oid4vci\offers;
use tool_certledger\local\vault;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\privacy\provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Two people with a credential each, issued by a manager.
     *
     * @return array Manager, recipient, credentials of both recipients
     */
    private function create_data(): array {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $this->setUser($manager);
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        return [$manager, $user, $generator->create_credential(['userid' => $user->id]), $generator->create_credential()];
    }

    /**
     * Recipients and staff are found and get their data.
     */
    public function test_export(): void {
        global $DB;
        [$manager, $user, $issue, $other] = $this->create_data();
        document::get_or_create($issue->id);
        $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_connection();
        $this->getDataGenerator()->get_plugin_generator('tool_certledger')->use_digital_wallets();
        offers::create($DB->get_record(ledger::TABLE, ['id' => $issue->id]));
        ledger::revoke($issue->id, 'error');
        $context = \core\context\system::instance();
        $userlist = new userlist($context, 'tool_certledger');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$manager->id, $user->id, $other->userid], $userlist->get_userids());

        $root = get_string('pluginname', 'tool_certledger');
        $this->export_context_data_for_user((int) $user->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('ledger', 'tool_certledger'), $issue->id]);
        $this->assertSame('Ada Lovelace', $data->details['recipientname']);
        $this->assertSame(['HR system', 'revoked'], [$data->deliveries[0]['connection'], $data->deliveries[0]['action']]);
        $this->assertCount(1, $data->walletoffers);
        $files = writer::with_context($context)->get_files([$root, get_string('ledger', 'tool_certledger'), $issue->id]);
        $this->assertCount(1, $files);

        writer::reset();
        $this->export_context_data_for_user((int) $manager->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('privacy:actions', 'tool_certledger')]);
        // Three about credentials, and one for each of the signing keys.
        $this->assertCount(6, $data->actions);
    }

    /**
     * Alerts are exported for the person they are about and for the one who closed them.
     */
    public function test_alerts(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $closer = $this->getDataGenerator()->create_user();
        $about = alerts::raise('issued', $user->id, ['count' => 200], (int) $user->id);
        $this->setUser($closer);
        alerts::close((int) $about->id);
        $quota = alerts::raise('quota', '1', ['tenant' => 'Example Academy', 'left' => 1]);
        alerts::close((int) $quota->id);

        $context = \core\context\system::instance();
        $userlist = new userlist($context, 'tool_certledger');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$user->id, $closer->id], $userlist->get_userids());
        $path = [get_string('pluginname', 'tool_certledger'), get_string('alerts', 'tool_certledger')];
        $this->export_context_data_for_user((int) $user->id, $context, 'tool_certledger');
        $this->assertCount(1, writer::with_context($context)->get_data($path)->alerts);
        writer::reset();
        $this->export_context_data_for_user((int) $closer->id, $context, 'tool_certledger');
        $this->assertCount(2, writer::with_context($context)->get_data($path)->alerts);

        provider::delete_data_for_users(new approved_userlist($context, 'tool_certledger', [$user->id, $closer->id]));
        $this->assertEmpty(provider::get_contexts_for_userid((int) $user->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid((int) $closer->id)->get_contextids());
        $this->assertSame(1, $DB->count_records(alerts::TABLE));
    }

    /**
     * Payments and printed copies are exported and erased.
     */
    public function test_payments_and_prints(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $issue = $generator->create_credential(['templateid' => $generator->create_paid_template()]);
        $generator->create_connection(['way' => 'print']);
        $this->setUser((int) $issue->userid);
        print_orders::order((int) $issue->id, 'Ada Lovelace', 'London', 1);
        $clock->bump(90 * DAYSECS);
        $paymentid = $generator->pay_renewal($issue);

        $context = \core\context\system::instance();
        $root = get_string('pluginname', 'tool_certledger');
        $path = [$root, get_string('ledger', 'tool_certledger'), $issue->id];
        $this->export_context_data_for_user((int) $issue->userid, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data($path);
        $this->assertSame(['renewed', 'London'], [$data->payments[0]['status'], $data->prints[0]['address']]);
        $payment = [get_string('payments', 'payment'), ...$path, "payment-{$paymentid}"];
        $this->assertNotEmpty(writer::with_context($context)->get_data($payment));
        $this->assertSame((int) $context->id, provider::get_contextid_for_payment('renewal', (int) $issue->id));

        provider::delete_data_for_users(new approved_userlist($context, 'tool_certledger', [$issue->userid]));
        foreach (['payments', 'tool_certledger_payments', 'tool_certledger_prints'] as $table) {
            $this->assertSame(0, $DB->count_records($table));
        }
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Requests, decisions and external credentials are exported and erased.
     */
    public function test_approvals_and_external(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $user = $this->getDataGenerator()->create_user();
        $manager = $generator->create_approver();
        $details = ['proctoringreference' => 'S-1'];
        $request = $generator->create_request(['userid' => $user->id, 'details' => $details]);
        $waiting = $generator->create_request(['userid' => $user->id]);
        $this->setUser($user);
        $external = $generator->create_external(['userid' => $user->id]);
        $this->setUser($manager);
        requests::sign((int) $request->id, 1, 1, 'approved', 'Looks good');
        vault::review((int) $external->id, 'accepted');

        $context = \core\context\system::instance();
        $root = get_string('pluginname', 'tool_certledger');
        $this->export_context_data_for_user((int) $user->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('approvals', 'tool_certledger'), $request->id]);
        $this->assertSame('S-1', $data->details['proctoringreference']);
        $this->assertSame('Looks good', $data->decisions[0]['note']);
        $path = [$root, get_string('vault', 'tool_certledger'), $external->id];
        $this->assertSame('Crane licence', writer::with_context($context)->get_data($path)->name);
        $this->assertCount(1, writer::with_context($context)->get_files($path));

        writer::reset();
        $this->export_context_data_for_user((int) $manager->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('privacy:decisions', 'tool_certledger')]);
        $this->assertCount(1, $data->decisions);

        provider::delete_data_for_users(new approved_userlist($context, 'tool_certledger', [$user->id]));
        $this->assertEmpty(provider::get_contexts_for_userid((int) $user->id)->get_contextids());
        $this->assertSame('erased', $DB->get_field(requests::TABLE, 'status', ['id' => $waiting->id]));
        $this->assertSame([], requests::details($DB->get_record(requests::TABLE, ['id' => $request->id])));
        $this->assertFalse($DB->record_exists_select(requests::SIGNOFFS, 'note IS NOT NULL'));
        $this->assertNull(vault::file((int) $external->id));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Under legal hold, data are exported but not erased until the release.
     */
    public function test_legal_hold(): void {
        [, $user, $issue] = $this->create_data();
        hold::set($issue->id, 'Case 17');
        $context = \core\context\system::instance();
        $userlist = new approved_userlist($context, 'tool_certledger', [$user->id]);
        provider::delete_data_for_users($userlist);
        $this->assertNotSame([], verifier::claims($issue->id));

        $root = get_string('pluginname', 'tool_certledger');
        $this->export_context_data_for_user((int) $user->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('ledger', 'tool_certledger'), $issue->id]);
        $this->assertSame('Case 17', $data->holdnote);

        hold::release($issue->id);
        $this->assertSame([], verifier::claims($issue->id));
        $this->assertEmpty(provider::get_contexts_for_userid((int) $user->id)->get_contextids());
    }

    /**
     * Erasure concerns only the person who asked, and leaves the ledger intact.
     */
    public function test_delete(): void {
        [, $user, $issue, $other] = $this->create_data();
        $context = \core\context\system::instance();
        provider::delete_data_for_users(new approved_userlist($context, 'tool_certledger', [$user->id]));
        $this->assertSame([], verifier::claims($issue->id));
        $this->assertNotSame([], verifier::claims($other->id));
        $this->assertEmpty(provider::get_contexts_for_userid((int) $user->id)->get_contextids());
        $this->assertSame([], verifier::check_ledger());

        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame([], verifier::claims($other->id));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Several people are erased at once. Others keep their data, and what a manager did stays without the manager being named.
     */
    public function test_several_people(): void {
        global $DB;
        [$manager, $ada, $issue, $other] = $this->create_data();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $bob = $this->getDataGenerator()->create_user();
        $externals = [];
        foreach ([$ada, $bob, \core_user::get_user($other->userid)] as $person) {
            $this->setUser($person);
            $externals[$person->id] = $generator->create_external(['userid' => $person->id]);
            alerts::raise('issued', (string) $person->id, ['count' => 5], (int) $person->id);
        }
        $this->setUser($manager);
        $DB->set_field(alerts::TABLE, 'closedby', $manager->id, []);

        $context = \core\context\system::instance();
        $userlist = new userlist($context, 'tool_certledger');
        provider::get_users_in_context($userlist);
        $people = [$manager->id, $ada->id, $bob->id, $other->userid];
        $this->assertEqualsCanonicalizing(array_map('intval', $people), array_map('intval', $userlist->get_userids()));

        $gone = [$ada->id, $bob->id, $manager->id];
        provider::delete_data_for_users(new approved_userlist($context, 'tool_certledger', $gone));
        $this->assertSame([], verifier::claims((int) $issue->id));
        $this->assertNotSame([], verifier::claims((int) $other->id));
        $this->assertSame([(int) $externals[$other->userid]->id], array_map(
            'intval',
            $DB->get_fieldset_select(vault::TABLE, 'id', '1 = 1')
        ));
        $left = $DB->get_record(alerts::TABLE, [], '*', MUST_EXIST);
        $this->assertEquals([$other->userid, 0], [$left->userid, $left->closedby]);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Another context, for example of a course, has nothing to export or erase.
     */
    public function test_other_context(): void {
        [, $user, $issue] = $this->create_data();
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);
        $userlist = new userlist($context, 'tool_certledger');
        provider::get_users_in_context($userlist);
        $this->assertCount(0, $userlist);
        provider::delete_data_for_all_users_in_context($context);
        provider::delete_data_for_users(new approved_userlist($context, 'tool_certledger', [$user->id]));
        $this->assertNotSame([], verifier::claims((int) $issue->id));
    }

    /**
     * A learner gets what the print service said about the order, not which server could not be reached.
     */
    public function test_print_problem(): void {
        [, $user, $issue] = $this->create_data();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $generator->create_connection(['way' => 'print']);
        $generator->answer_requests([500]);
        $order = print_orders::order((int) $issue->id, 'Ada', 'London', 1);
        try {
            print_orders::send((int) $order->id);
            $this->fail('Sent');
        } catch (\tool_certledger\local\integration\delivery_exception $e) {
            $this->assertStringContainsString('500', $e->reason);
        }
        $context = \core\context\system::instance();
        $path = [get_string('pluginname', 'tool_certledger'), get_string('ledger', 'tool_certledger'), $issue->id];
        $export = function () use ($user, $context, $path): array {
            writer::reset();
            $this->export_context_data_for_user((int) $user->id, $context, 'tool_certledger');
            return writer::with_context($context)->get_data($path)->prints[0];
        };
        $this->assertNull($export()['problem']);
        print_orders::report($order->reference, 'failed', '', 'Unknown street');
        $this->assertSame('Unknown street', $export()['problem']);
    }
}
