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

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use tool_certledger\local\signing\issuer;
use tool_certledger\local\signing\key_store;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\cards::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\card_token::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\cards_exported::class)]
/**
 * Tests for the data for smartcards.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\cards
 * @covers     \tool_certledger\local\signing\card_token
 * @covers     \tool_certledger\event\cards_exported
 */
final class cards_test extends \advanced_testcase {
    /**
     * Addresses and the content of a card as other programs write it.
     *
     * @return array
     */
    public static function ndef_provider(): array {
        return [
            'https' => ['https://example.com', '0010' . 'd1010c55' . '04' . bin2hex('example.com')],
            'www' => ['https://www.example.com', '0010' . 'd1010c55' . '02' . bin2hex('example.com')],
            'other' => ['ftp://a', '000c' . 'd1010855' . '00' . bin2hex('ftp://a')],
            'long' => [
                'https://' . str_repeat('a', 300),
                '0134' . 'c1010000012d55' . '04' . str_repeat('61', 300),
            ],
        ];
    }

    /**
     * A phone can read the address.
     *
     * @dataProvider ndef_provider
     * @param string $url
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ndef_provider')]
    public function test_ndef_file(string $url, string $expected): void {
        $this->assertSame($expected, bin2hex(cards::ndef_file($url)));
    }

    /**
     * The list has the credentials of a template that count, in the order of the columns.
     */
    public function test_rows(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['validitydays' => 10, 'gracedays' => 5]);
        $make = fn(): \stdClass => $generator->create_credential([
            'templateid' => $templateid,
            'userid' => $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'L', 'idnumber' => 'P-1'])->id,
        ]);
        $old = $make();
        $clock->bump(12 * DAYSECS);
        $new = $make();
        $revoked = $make();
        ledger::revoke((int) $revoked->id, 'error');
        $generator->create_credential();

        $rows = iterator_to_array(cards::rows($templateid), false);
        $this->assertSame([$old->code, $new->code], array_column($rows, 'code'));
        $this->assertSame(array_keys(cards::columns()), array_keys($rows[0]));
        $this->assertSame(['Ada L', 'P-1', ''], [$rows[0]['recipient'], $rows[0]['idnumber'], $rows[0]['token']]);
        $this->assertStringContainsString(strtoupper(bin2hex($old->code)), $rows[0]['ndef']);
        $this->assertCount(1, iterator_to_array(cards::rows($templateid, (int) $new->timeissued), false));

        $clock->bump(4 * DAYSECS);
        $this->assertCount(1, iterator_to_array(cards::rows($templateid), false));
    }

    /**
     * A reader can check the token with the published key. It ends with the grace period and has no name.
     */
    public function test_token(): void {
        $this->resetAfterTest();
        key_store::replace();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['validitydays' => 10, 'gracedays' => 5]);
        $issue = $generator->create_credential(['templateid' => $templateid]);
        $row = iterator_to_array(cards::rows($templateid), false)[0];
        $claims = JWT::decode($row['token'], JWK::parseKeySet(issuer::document('jwks')));
        $this->assertEquals((object) [
            'iss' => issuer::id(),
            'jti' => $issue->code,
            'template' => $templateid,
            'nbf' => (int) $issue->timeissued,
            'exp' => (int) $issue->graceuntil,
        ], $claims);
    }

    /**
     * Downloads are in the logs.
     */
    public function test_event(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        \tool_certledger\event\cards_exported::create_from_template(7, 'csv')->trigger();
        $event = $sink->get_events()[0];
        $this->assertStringContainsString("id '7'", $event->get_description());
        $this->assertStringContainsString('cards.php', $event->get_url()->out(false));
        $this->assertSame(get_string('event:cards_exported', 'tool_certledger'), $event->get_name());
    }
}
