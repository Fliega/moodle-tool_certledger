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

use tool_certledger\local\credits\report;
use tool_certledger\local\integration\message;
use tool_certledger\local\pdf\html_page;
use tool_certledger\local\pdf\layout;
use tool_certledger\local\signing\export;
use tool_certledger\local\signing\key_store;
use tool_certledger\local\wallet\apple_pass;
use tool_certledger\local\wallet\google_pass;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\export::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\layout::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\apple_pass::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\google_pass::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\credits\report::class)]
/**
 * Tests for names with signs that mean something in HTML, in everything that leaves the site.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\export
 * @covers     \tool_certledger\local\pdf\layout
 * @covers     \tool_certledger\local\wallet\apple_pass
 * @covers     \tool_certledger\local\wallet\google_pass
 * @covers     \tool_certledger\local\integration\message
 * @covers     \tool_certledger\local\credits\report
 */
final class names_test extends \advanced_testcase {
    /** @var string A name that must not become bold anywhere */
    private const PERSON = "<b>Ann</b> O'Neill & Co";

    /** @var string */
    private const TEMPLATE = 'Gas & "steam" safety';

    /** @var string */
    private const DESCRIPTION = 'Leak rate <5 % (p<0.05), A & B';

    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an empty ledger.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * A credential in which everything has such signs.
     *
     * @return \stdClass
     */
    private function create_credential(): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['firstname' => 'x', 'lastname' => "O'Neill & Co"]);
        // Accounts from another system do not pass through the form.
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $user->id]);
        $templateid = $this->generator->create_template([
            'name' => self::TEMPLATE,
            'description' => self::DESCRIPTION,
            'tenantid' => $this->generator->create_tenant(['name' => 'Miller & Sons']),
            'validitydays' => 10,
        ]);
        return $this->generator->create_credential(['templateid' => $templateid, 'userid' => $user->id]);
    }

    /**
     * Pages show the names as they are written.
     */
    public function test_pages(): void {
        global $PAGE;
        $issue = $this->create_credential();
        $renderer = $PAGE->get_renderer('core');
        $pages = [
            'verify' => new \tool_certledger\output\verify_page($issue->code),
            'my' => new \tool_certledger\output\my_page((int) $issue->userid),
        ];
        foreach ($pages as $name => $page) {
            $html = $renderer->render_from_template("tool_certledger/{$name}", $page->export_for_template($renderer));
            $this->assertStringContainsString(s(self::TEMPLATE), $html, $name);
            $this->assertStringContainsString(s(self::DESCRIPTION), $html, $name);
            $this->assertStringNotContainsString('<b>Ann', $html, $name);
            $this->assertStringNotContainsString('&amp;amp;', $html, $name);
            $this->assertStringNotContainsString('&amp;lt;', $html, $name);
        }
    }

    /**
     * The PDF file and the page for other programs that make one.
     */
    public function test_document(): void {
        $issue = $this->create_credential();
        $page = new layout(design::default(), [], json_decode($issue->payload), self::PERSON, false);
        $texts = implode("\n", array_column($page->elements(), 'text'));
        foreach ([self::PERSON, self::TEMPLATE, self::DESCRIPTION, 'Miller & Sons'] as $text) {
            $this->assertStringContainsString($text, $texts);
        }
        $html = html_page::build($page);
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Ann', $html);
        $this->assertStringStartsWith('%PDF-', document::get_or_create((int) $issue->id)->get_content());
    }

    /**
     * Signed files are data, so nothing is escaped or cut there.
     */
    public function test_signed_files(): void {
        $issue = $this->create_credential();
        key_store::replace();
        $badge = json_decode(export::make((int) $issue->id, 'badge'));
        $this->assertSame(self::TEMPLATE, $badge->name);
        $this->assertSame(self::DESCRIPTION, $badge->credentialSubject->achievement->description);
        $this->assertSame(self::PERSON, $badge->credentialSubject->identifier[0]->identityHash);
        $this->assertSame('Miller & Sons', $badge->issuer->name);

        $parts = explode('~', export::make((int) $issue->id, 'sdjwt', ['recipientname']));
        $disclosure = json_decode(base64_decode(strtr($parts[1], '-_', '+/')));
        $this->assertSame(self::PERSON, $disclosure[2]);
    }

    /**
     * Passes for the wallets of phones.
     */
    public function test_passes(): void {
        $issue = $this->create_credential();
        $this->generator->use_apple_wallet();
        $path = make_request_directory() . '/pass.zip';
        file_put_contents($path, apple_pass::make($issue));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $pass = json_decode($zip->getFromName('pass.json'), true)['generic'];
        $this->assertSame(self::PERSON, $pass['primaryFields'][0]['value']);
        $this->assertSame(self::TEMPLATE, $pass['secondaryFields'][0]['value']);

        $this->generator->use_google_wallet();
        $claims = json_decode(base64_decode(strtr(explode('.', basename(google_pass::url($issue)->out(false)))[1], '-_', '+/')));
        $object = $claims->payload->genericObjects[0];
        $this->assertSame(self::TEMPLATE, $object->header->defaultValue->value);
        $this->assertSame(self::PERSON, $object->textModulesData[0]->body);
    }

    /**
     * Files for spreadsheets, cards and other systems.
     */
    public function test_exports(): void {
        global $DB;
        $issue = $this->create_credential();
        $issue->idnumber = '';
        $row = report::row($issue);
        $this->assertSame(
            [self::PERSON, self::TEMPLATE, 'Miller & Sons'],
            [$row['recipient'], $row['credential'], $row['issuer']]
        );
        $card = iterator_to_array(cards::rows((int) $issue->templateid), false)[0];
        $this->assertContains(self::PERSON, $card);
        $this->assertContains(self::TEMPLATE, $card);

        $connection = $this->generator->create_connection(['personal' => 1]);
        $record = $DB->get_record(ledger::TABLE, ['id' => $issue->id]);
        $body = message::make($connection, $record, 'issued', time());
        $this->assertStringContainsString(json_encode(self::TEMPLATE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $body);
        $this->assertStringContainsString("<b>Ann</b> O'Neill & Co", json_encode(
            json_decode($body),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));
    }
}
