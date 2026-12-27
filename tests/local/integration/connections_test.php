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

use tool_certledger\event\connection_created;
use tool_certledger\event\connection_deleted;
use tool_certledger\event\connection_updated;
use tool_certledger\output\connections_page;
use tool_certledger\output\deliveries_page;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\connections::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\connections_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\deliveries_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\connection_event::class)]
/**
 * Tests for connections and how they are shown.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\integration\connections
 * @covers     \tool_certledger\output\connections_page
 * @covers     \tool_certledger\output\deliveries_page
 * @covers     \tool_certledger\event\connection_event
 */
final class connections_test extends \advanced_testcase {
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
     * Secrets are stored encrypted, and a token stays until it is replaced or removed.
     */
    public function test_save(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $connection = $this->generator->create_connection(['token' => 'T-1']);
        $secret = connections::secret($connection);
        $this->assertStringNotContainsString($secret, json_encode($connection));
        $this->assertStringNotContainsString('T-1', $connection->token);

        connections::save((object) ['id' => $connection->id, 'name' => 'Gate', 'token' => '', 'way' => 'upload']);
        $changed = $DB->get_record(connections::TABLE, ['id' => $connection->id]);
        $this->assertSame(['Gate', 'webhook'], [$changed->name, $changed->way]);
        $this->assertSame('T-1', \core\encryption::decrypt($changed->token));
        connections::save((object) ['id' => $connection->id, 'removetoken' => 1]);
        $this->assertNull($DB->get_field(connections::TABLE, 'token', ['id' => $connection->id]));

        connections::replace_secret((int) $connection->id);
        $changed = $DB->get_record(connections::TABLE, ['id' => $connection->id]);
        $this->assertNotSame($secret, connections::secret($changed));

        $this->generator->create_credential();
        $this->assertSame(1, $DB->count_records(outbox::TABLE));
        $sink->clear();
        connections::delete((int) $connection->id);
        $this->assertSame([0, 0], [$DB->count_records(outbox::TABLE), $DB->count_records(connections::TABLE)]);
        $this->assertInstanceOf(connection_deleted::class, $sink->get_events()[0]);
    }

    /**
     * Addresses of a connection to https://hr.example.com/a.
     *
     * @return array[]
     */
    public static function address_provider(): array {
        return [
            'other path' => ['https://HR.example.com:443/b?c=1', true],
            'other host' => ['https://hr.example.org/a', false],
            'other port' => ['https://hr.example.com:8443/a', false],
            'no address' => ['', false],
        ];
    }

    /**
     * A token is not sent to another server than the one it was entered for.
     *
     * @dataProvider address_provider
     * @param string $url New address
     * @param bool $kept Whether the token stays
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('address_provider')]
    public function test_token_belongs_to_server(string $url, bool $kept): void {
        global $DB;
        $connection = $this->generator->create_connection(['token' => 'T-1', 'url' => 'https://hr.example.com/a']);
        $this->assertSame(!$kept, connections::loses_token($connection, $url));
        connections::save((object) ['id' => $connection->id, 'url' => $url, 'token' => '']);
        $token = $DB->get_field(connections::TABLE, 'token', ['id' => $connection->id]);
        $this->assertSame($kept ? 'T-1' : null, $kept ? \core\encryption::decrypt($token) : $token);
        connections::save((object) ['id' => $connection->id, 'url' => 'https://new.example.com', 'token' => 'T-2']);
        $token = $DB->get_field(connections::TABLE, 'token', ['id' => $connection->id]);
        $this->assertSame('T-2', \core\encryption::decrypt($token));
    }

    /**
     * Changes are in the logs of Moodle.
     */
    public function test_events(): void {
        $sink = $this->redirectEvents();
        $id = (int) $this->generator->create_connection()->id;
        connections::save((object) ['id' => $id, 'enabled' => 0]);
        $events = $sink->get_events();
        $this->assertSame([connection_created::class, connection_updated::class], array_map('get_class', $events));
        foreach ($events as $event) {
            $this->assertEquals($id, $event->objectid);
            $this->assertStringContainsString("'{$id}'", $event->get_description());
            $this->assertStringContainsString('connections.php', $event->get_url()->out());
        }
    }

    /**
     * An unknown way is refused.
     */
    public function test_unknown_way(): void {
        $this->expectException(\coding_exception::class);
        $this->generator->create_connection(['way' => 'pigeon']);
    }

    /**
     * The pages show what waits and what has failed, but no secrets.
     */
    public function test_pages(): void {
        global $DB, $PAGE;
        $tenantid = $this->generator->create_tenant(['name' => 'Safety & Co']);
        $connection = $this->generator->create_connection(['tenantid' => $tenantid, 'token' => 'T-1']);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        for ($i = 0; $i < 2; $i++) {
            $this->generator->create_credential(['templateid' => $templateid]);
        }
        $first = $DB->get_field_sql('SELECT MIN(id) FROM {tool_certledger_deliveries}');
        $DB->update_record(outbox::TABLE, (object) ['id' => $first, 'status' => 'failed', 'lasterror' => 'HTTP 400']);

        $output = $PAGE->get_renderer('core');
        $row = (new connections_page())->export_for_template($output)['connections'][0];
        $this->assertSame(['Safety & Co', 1, 1], [$row['issuer'], $row['waiting'], $row['failed']]);

        $data = (new deliveries_page($connection))->export_for_template($output);
        $this->assertSame(['', 'HTTP 400'], array_column($data['deliveries'], 'problem'));
        $this->assertStringNotContainsString(connections::secret($connection), json_encode($data, JSON_UNESCAPED_SLASHES));
        $html = $output->render_from_template('tool_certledger/deliveries', $data);
        $this->assertStringContainsString(get_string('retryfailed', 'tool_certledger'), $html);
    }
}
