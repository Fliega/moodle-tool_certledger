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
use tool_certledger\local\document;
use tool_certledger\local\verifier;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\privacy\provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
        [$manager, $user, $issue, $other] = $this->create_data();
        document::get_or_create($issue->id);
        $context = \core\context\system::instance();
        $userlist = new userlist($context, 'tool_certledger');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$manager->id, $user->id, $other->userid], $userlist->get_userids());

        $root = get_string('pluginname', 'tool_certledger');
        $this->export_context_data_for_user((int) $user->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('ledger', 'tool_certledger'), $issue->id]);
        $this->assertSame('Ada Lovelace', $data->details['recipientname']);
        $files = writer::with_context($context)->get_files([$root, get_string('ledger', 'tool_certledger'), $issue->id]);
        $this->assertCount(1, $files);

        writer::reset();
        $this->export_context_data_for_user((int) $manager->id, $context, 'tool_certledger');
        $data = writer::with_context($context)->get_data([$root, get_string('privacy:actions', 'tool_certledger')]);
        $this->assertCount(2, $data->actions);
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
}
