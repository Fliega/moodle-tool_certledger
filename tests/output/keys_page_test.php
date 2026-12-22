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

namespace tool_certledger\output;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\keys_page::class)]
/**
 * Tests for the page with the signing keys.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\output\keys_page
 */
final class keys_page_test extends \advanced_testcase {
    /**
     * State of the certificate, and what is wrong with it.
     */
    public function test_pdf_signature(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $export = fn(): array => (new keys_page())->export_for_template($PAGE->get_renderer('core'))['pdf'];
        $this->assertFalse($export()['signed']);
        $this->assertNull($export()['problem']);

        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $generator->sign_documents();
        $this->assertSame('Example Academy', $export()['name']);
        $this->assertFalse($export()['expiring']);
        $generator->sign_documents($generator->create_p12('Example Academy', ['days' => 20]));
        $this->assertTrue($export()['expiring']);

        set_config('p12file', '/does/not/exist', 'tool_certledger');
        $this->assertFalse($export()['signed']);
        $this->assertStringContainsString('/does/not/exist', $export()['problem']);
    }

    /**
     * What is set up for wallets, and what is wrong with it.
     */
    public function test_wallets(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $export = fn(): array => (new keys_page())->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($export()['wallets']['none']);
        $this->assertFalse($export()['walletkeymissing']);

        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $generator->use_apple_wallet(['days' => 20]);
        $generator->use_google_wallet();
        $generator->use_digital_wallets();
        $wallets = $export()['wallets'];
        $this->assertSame([], $wallets['problems']);
        $this->assertSame('pass.com.example.credentials', $wallets['passtype']);
        $this->assertTrue($wallets['expiring']);
        $this->assertSame('wallet@example.com', $wallets['account']);
        $this->assertCount(2, $wallets['addresses']);

        set_config('applep12file', '/does/not/exist', 'tool_certledger');
        set_config('googlekeyfile', '/not/there', 'tool_certledger');
        $this->assertCount(2, $export()['wallets']['problems']);

        // A site that had keys before there were wallets.
        $DB->delete_records('tool_certledger_keys', ['algorithm' => 'ES256']);
        $this->assertTrue($export()['ready']);
        $this->assertTrue($export()['walletkeymissing']);
        $this->assertNull($export()['wallets']['addresses']);
    }
}
