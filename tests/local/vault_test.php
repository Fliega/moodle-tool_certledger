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

namespace tool_certledger\local;

use tool_certledger\event\external_added;
use tool_certledger\event\external_deleted;
use tool_certledger\event\external_reviewed;
use tool_certledger\task\notify_holder;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\vault::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\notify_holder::class)]
/**
 * Tests for external credentials.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\vault
 * @covers     \tool_certledger\task\notify_holder
 */
final class vault_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an empty vault and someone who may review.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * The holder learns of the result, and the ledger knows only a digest.
     */
    public function test_review(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $record = $this->generator->create_external();
        $this->assertNull(chain::head());
        $this->assertSame(1, vault::count_reviewable(2));
        vault::review((int) $record->id, 'rejected', 'The file cannot be read.');
        $this->assertSame(0, vault::count_reviewable(2));
        $this->assertStringNotContainsString('Crane', chain::head()->details);
        $this->assertSame([], verifier::check_ledger());
        $this->assertSame(
            [external_added::class, external_reviewed::class],
            array_values(array_filter(
                array_map(fn($event): string => $event::class, $sink->get_events()),
                fn(string $class): bool => str_starts_with($class, 'tool_certledger')
            ))
        );
        try {
            vault::review((int) $record->id, 'accepted');
            $this->fail('Reviewed twice');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:externalreviewed', $e->errorcode);
        }

        $sink->close();
        $record = $DB->get_record(vault::TABLE, ['id' => $record->id]);
        \tool_certledger\observer::external_reviewed(external_reviewed::create_from_record($record));
        $messages = $this->redirectMessages();
        $this->runAdhocTasks(notify_holder::class);
        [$message] = $messages->get_messages();
        $this->assertEquals($record->userid, $message->useridto);
        $this->assertStringContainsString('The file cannot be read.', $message->fullmessage);
    }

    /**
     * Nobody reviews their own credential.
     */
    public function test_own(): void {
        $record = $this->generator->create_external(['userid' => get_admin()->id]);
        $this->assertSame(0, vault::count_reviewable((int) get_admin()->id));
        $this->expectExceptionMessage(get_string('error:externalown', 'tool_certledger'));
        vault::review((int) $record->id, 'accepted');
    }

    /**
     * The ledger notes when something that was reviewed is deleted.
     */
    public function test_delete(): void {
        $waiting = $this->generator->create_external();
        $rejected = $this->generator->create_external();
        vault::review((int) $rejected->id, 'rejected');
        $sink = $this->redirectEvents();
        vault::delete((int) $waiting->id);
        $this->assertSame('externalrejected', chain::head()->action);
        $this->assertInstanceOf(external_deleted::class, $sink->get_events()[0]);
        vault::delete((int) $rejected->id);
        $this->assertSame('externaldeleted', chain::head()->action);
        $this->assertNull(vault::file((int) $rejected->id));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Changes to details, file, result or the record itself are found.
     */
    public function test_check(): void {
        global $DB;
        $record = $this->generator->create_external();
        vault::review((int) $record->id, 'rejected');
        $record = $DB->get_record(vault::TABLE, ['id' => $record->id]);
        foreach (['name' => 'Other', 'status' => 'accepted', 'timeexpires' => 5, 'reviewerid' => 7] as $field => $value) {
            $DB->set_field(vault::TABLE, $field, $value, ['id' => $record->id]);
            $this->assertCount(1, vault::check(), $field);
            $DB->set_field(vault::TABLE, $field, $record->$field, ['id' => $record->id]);
        }
        $this->assertSame([], vault::check());
        vault::file((int) $record->id)->delete();
        $this->assertCount(1, vault::check());
        $DB->delete_records(vault::TABLE, ['id' => $record->id]);
        $this->assertCount(1, vault::check());
    }

    /**
     * One person cannot fill the queue.
     */
    public function test_limit(): void {
        $userid = $this->getDataGenerator()->create_user()->id;
        for ($i = 0; $i < vault::MAX_WAITING; $i++) {
            $this->generator->create_external(['userid' => $userid]);
        }
        $this->expectExceptionMessage(get_string('error:externalmany', 'tool_certledger', vault::MAX_WAITING));
        $this->generator->create_external(['userid' => $userid]);
    }

    /**
     * What was accepted can expire.
     */
    public function test_status(): void {
        $record = (object) ['status' => 'accepted', 'timeexpires' => 1];
        $this->assertSame('expired', vault::status($record));
        $this->assertSame('pending', vault::status((object) ['status' => 'pending', 'timeexpires' => 1]));
        $this->assertSame('accepted', vault::status((object) ['status' => 'accepted', 'timeexpires' => 0]));
    }
}
