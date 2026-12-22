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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\verifier::class)]
/**
 * Tests for finding changes in the database.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\verifier
 */
final class verifier_test extends \advanced_testcase {
    /**
     * Creates a revoked and two valid credentials.
     *
     * @return \stdClass The second one, valid
     */
    private function create_ledger(): \stdClass {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        ledger::revoke($generator->create_credential()->id, 'error');
        $issue = $generator->create_credential();
        $generator->create_credential();
        $this->assertSame([], verifier::check_ledger());
        return $issue;
    }

    /**
     * The clock may move on between a record and its entry in the chain.
     */
    public function test_slow_clock(): void {
        $this->resetAfterTest();
        \core\di::set(\core\clock::class, new class implements \core\clock {
            /** @var int */
            private int $time = 1800000000;

            /**
             * A second later each time.
             *
             * @return \DateTimeImmutable
             */
            public function now(): \DateTimeImmutable {
                return new \DateTimeImmutable('@' . $this->time());
            }

            /**
             * A second later each time.
             *
             * @return int
             */
            public function time(): int {
                return $this->time++;
            }
        });
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->setAdminUser();
        $external = $generator->create_external();
        $request = $generator->create_request();
        $this->setUser($generator->create_approver());
        $this->assertNotNull(approval\requests::sign((int) $request->id, 1, 1, 'approved'));
        vault::review((int) $external->id, 'accepted');
        $revoked = $generator->create_credential();
        ledger::revoke((int) $revoked->id, 'error');
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Changes to a credential.
     *
     * @return array
     */
    public static function change_provider(): array {
        return [
            'payload' => ['payload', '{}'],
            'expiry' => ['timeexpires', 4000000000],
            'issue date' => ['timeissued', 1],
            'template' => ['templateid', 999999],
            'recipient' => ['userid', 2],
            'code' => ['code', '00000000000000000000000000000000'],
            'status' => ['status', 'revoked'],
            'document' => ['filehash', 'abc'],
            'grace period' => ['graceuntil', 4000000000],
            'credits' => ['credits', 500],
            'legal hold' => ['legalhold', 1],
            'tenant' => ['tenantid', 7],
        ];
    }

    /**
     * Every changed column is noticed.
     *
     * @dataProvider change_provider
     * @param string $field
     * @param string|int $value
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('change_provider')]
    public function test_changed_credential(string $field, string|int $value): void {
        global $DB;
        $issue = $this->create_ledger();
        $DB->set_field(ledger::TABLE, $field, $value, ['id' => $issue->id]);
        $this->assertFalse(verifier::is_intact($DB->get_record(ledger::TABLE, ['id' => $issue->id])));
        $this->assertCount(1, verifier::check_ledger());
    }

    /**
     * A revoked credential cannot be made valid again.
     */
    public function test_revocation_removed(): void {
        global $DB;
        $this->create_ledger();
        $revoked = $DB->get_record(ledger::TABLE, ['status' => 'revoked']);
        $DB->set_field(ledger::TABLE, 'status', 'active', ['id' => $revoked->id]);
        $this->assertCount(1, verifier::check_ledger());

        // Removing the entry as well leaves a gap.
        $DB->delete_records(chain::TABLE, ['action' => 'revoked']);
        $this->assertStringContainsString('does not follow', implode(' ', verifier::check_ledger()));
    }

    /**
     * Another name is noticed.
     */
    public function test_changed_name(): void {
        global $DB;
        $issue = $this->create_ledger();
        $disclosure = claim::create('recipientname', 'Mallory')->disclosure;
        $DB->set_field(ledger::CLAIMS, 'disclosure', $disclosure, ['issueid' => $issue->id, 'name' => 'recipientname']);
        $this->assertFalse(verifier::is_intact($issue));
    }

    /**
     * Changed entries and deleted credentials are noticed.
     */
    public function test_changed_chain(): void {
        global $DB;
        $issue = $this->create_ledger();
        $DB->set_field(chain::TABLE, 'actorid', 77, ['issueid' => $issue->id]);
        $this->assertStringContainsString('changed', implode(' ', verifier::check_ledger()));
        $DB->delete_records(ledger::TABLE, ['id' => $issue->id]);
        $this->assertStringContainsString('deleted', implode(' ', verifier::check_ledger()));
    }

    /**
     * Erasure keeps the credential verifiable.
     */
    public function test_erased(): void {
        $issue = $this->create_ledger();
        ledger::erase($issue->id);
        $this->assertSame([], verifier::claims($issue->id));
        $this->assertTrue(verifier::is_intact(verifier::find($issue->code)));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Unknown and malformed codes find nothing.
     */
    public function test_find(): void {
        $this->create_ledger();
        foreach (['', 'abc', str_repeat('0', 32), str_repeat('z', 32)] as $code) {
            $this->assertNull(verifier::find($code));
        }
    }
}
