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

namespace tool_certledger\local\signing;

use tool_certledger\local\binder;
use tool_certledger\local\chain;
use tool_certledger\local\integration\connections;
use tool_certledger\local\integration\delivery_exception;
use tool_certledger\local\integration\outbox;
use tool_certledger\local\ledger;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\key_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\signing_key::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\binder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\connections::class)]
/**
 * Tests that private keys, passwords and tokens stay where they are.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\key_store
 * @covers     \tool_certledger\local\signing\signing_key
 * @covers     \tool_certledger\local\binder
 * @covers     \tool_certledger\local\integration\connections
 */
final class secrecy_test extends \advanced_testcase {
    /** @var string Token of a connection */
    private const TOKEN = 'tok-5f0e9c1b7a';

    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /** @var string[] What must not appear anywhere */
    private array $secrets = [];

    /** @var \stdClass */
    private \stdClass $connection;

    /**
     * A site with keys and a connection with a token.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        key_store::replace();
        $this->connection = $this->generator->create_connection(['token' => self::TOKEN, 'personal' => 1]);
        $this->secrets = [self::TOKEN, $this->connection->token, connections::secret($this->connection)];
        foreach ($DB->get_records(key_store::TABLE) as $key) {
            $plain = \core\encryption::decrypt($key->secret);
            // The first line of a PEM file is the same for every key.
            $this->secrets[] = str_contains($plain, "\n") ? explode("\n", $plain)[2] : $plain;
            $this->secrets[] = $key->secret;
        }
        $this->assertCount(9, array_filter($this->secrets));
    }

    /**
     * Checks a text for all secrets.
     *
     * @param string $text
     * @param string $where
     */
    private function assert_clean(string $text, string $where): void {
        $this->assertNotSame('', $text, $where);
        foreach ($this->secrets as $secret) {
            foreach ([$secret, trim(json_encode($secret), '"'), base64_encode($secret)] as $form) {
                $this->assertStringNotContainsString($form, $text, $where);
            }
        }
    }

    /**
     * Files that people download, documents for verifiers, the chain, events and pages contain none.
     */
    public function test_exports(): void {
        global $DB, $PAGE;
        $events = $this->redirectEvents();
        $issue = $this->generator->create_credential();
        foreach (['badge', 'badgejwt', 'sdjwt'] as $format) {
            $this->assert_clean(export::make((int) $issue->id, $format), $format);
        }
        foreach (['', 'jwks', 'metadata', 'type'] as $view) {
            $this->assert_clean(json_encode(issuer::document($view)), "issuer {$view}");
        }
        $clock = \core\di::get(\core\clock::class);
        $folder = make_request_directory();
        $path = (new binder($clock->time() - DAYSECS, $clock->time() + DAYSECS, documents: true))->make();
        get_file_packer('application/zip')->extract_to_pathname($path, $folder);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder)) as $file) {
            if ($file->isFile() && $file->getSize()) {
                $this->assert_clean(file_get_contents($file->getPathname()), $file->getFilename());
            }
        }
        key_store::replace();
        connections::replace_secret((int) $this->connection->id);
        $this->assert_clean(json_encode($DB->get_records(chain::TABLE)), 'chain');
        foreach ($events->get_events() as $event) {
            $this->assert_clean(json_encode($event->get_data()) . $event->get_description(), $event->eventname);
        }

        $renderer = $PAGE->get_renderer('core');
        $keys = (new \tool_certledger\output\keys_page())->export_for_template($renderer);
        $this->assert_clean(json_encode($keys), 'keys page');
        $list = (new \tool_certledger\output\connections_page())->export_for_template($renderer);
        $this->assert_clean(json_encode($list), 'connections page');
    }

    /**
     * If the site was moved without its secret folder, the error does not repeat what could not be read.
     */
    public function test_unreadable_key(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $broken = 'sodium:' . base64_encode(random_bytes(80));
        $DB->set_field(key_store::TABLE, 'secret', $broken, []);
        $this->secrets[] = $broken;
        foreach (['badge', 'badgejwt', 'sdjwt'] as $format) {
            try {
                export::make((int) $issue->id, $format);
                $this->fail("Signed {$format} without a key");
            } catch (\moodle_exception $e) {
                $this->assert_clean($e->getMessage() . $e->debuginfo . json_encode($e->a), $format);
            }
        }
    }

    /**
     * What is noted about a failed request names the problem, not the token that was sent with it.
     */
    public function test_failed_request(): void {
        global $DB;
        $requests = $this->generator->answer_requests([0, 401]);
        $this->generator->create_credential();
        foreach ([1, 2] as $attempt) {
            try {
                outbox::test($this->connection);
                $this->fail('Sent');
            } catch (delivery_exception $e) {
                $this->assert_clean($e->reason . $e->getMessage(), "attempt {$attempt}");
            }
        }
        // It did leave the site, but only in the header.
        $this->assertSame('Bearer ' . self::TOKEN, $requests[0]->getHeaderLine('Authorization'));
        $this->assert_clean((string) $requests[0]->getBody() . $requests[0]->getUri(), 'request');
        outbox::send();
        $this->assertGreaterThan(0, $DB->count_records(outbox::TABLE));
        $this->assert_clean(json_encode($DB->get_records(outbox::TABLE)), 'deliveries');
        $this->assertSame(1, $DB->count_records(ledger::TABLE));
    }
}
