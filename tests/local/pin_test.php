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

namespace tool_certledger\local;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pin::class)]
/**
 * Tests for the PIN.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\pin
 */
final class pin_test extends \advanced_testcase {
    /**
     * The current record.
     *
     * @param int $id
     * @return \stdClass
     */
    private function read(int $id): \stdClass {
        global $DB;
        return $DB->get_record(ledger::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * The PIN stays the same until a new one is made. It is stored encrypted and deleted on erasure.
     */
    public function test_get_and_renew(): void {
        $this->resetAfterTest();
        $id = (int) $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential()->id;
        $this->assertSame('wrong', pin::check($id, ''));
        $pin = pin::get($this->read($id));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $pin);
        $this->assertSame($pin, pin::get($this->read($id)));
        $this->assertStringStartsWith('sodium:', $this->read($id)->pin);
        $this->assertSame('ok', pin::check($id, ' ' . substr($pin, 0, 3) . ' ' . substr($pin, 3)));
        $this->assertSame([], verifier::check_ledger());

        $before = $this->read($id)->pin;
        pin::renew($id);
        $this->assertNotSame($before, $this->read($id)->pin);

        ledger::erase($id);
        $this->assertNull($this->read($id)->pin);
    }

    /**
     * After too many wrong attempts not even the right PIN helps for a while.
     */
    public function test_pause(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $id = (int) $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential()->id;
        $pin = pin::get($this->read($id));
        for ($i = 1; $i < pin::ATTEMPTS; $i++) {
            $this->assertSame('wrong', pin::check($id, 'x'));
        }
        // The right PIN starts the count again.
        $this->assertSame('ok', pin::check($id, $pin));
        for ($i = 1; $i <= pin::ATTEMPTS; $i++) {
            $this->assertSame('wrong', pin::check($id, 'x'));
        }
        $this->assertSame('paused', pin::check($id, $pin));
        $clock->bump(pin::PAUSE);
        $this->assertSame('ok', pin::check($id, $pin));
    }

    /**
     * A PIN that cannot be decrypted, as after a move to another server, is replaced.
     */
    public function test_unreadable(): void {
        global $DB;
        $this->resetAfterTest();
        $id = (int) $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_credential()->id;
        $DB->set_field(ledger::TABLE, 'pin', 'sodium:' . base64_encode(random_bytes(60)), ['id' => $id]);
        $this->assertNull(pin::decrypt($this->read($id)));
        $this->assertSame('ok', pin::check($id, pin::get($this->read($id))));
    }
}
