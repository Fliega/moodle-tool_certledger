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

namespace tool_certledger\local\pades;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\signer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\p12_signer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\command_signer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\program::class)]
/**
 * Tests for the ways to sign.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\pades\signer
 * @covers     \tool_certledger\local\pades\p12_signer
 * @covers     \tool_certledger\local\pades\command_signer
 * @covers     \tool_certledger\local\program
 */
final class signer_test extends \advanced_testcase {
    /**
     * Sets up a program that signs with a key on disk, as a stand-in for hardware.
     *
     * @param string $script Gets the name of the key as $KEY
     */
    private function use_program(string $script): void {
        $p12 = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_p12();
        openssl_pkcs12_read($p12, $parts, 'secret');
        $directory = make_request_directory();
        file_put_contents("{$directory}/key.pem", $parts['pkey']);
        file_put_contents("{$directory}/chain.pem", $parts['cert'] . implode('', $parts['extracerts']));
        file_put_contents("{$directory}/program", "#!/bin/sh\nKEY={$directory}/key.pem\n{$script}\n");
        chmod("{$directory}/program", 0700);
        set_config('pdfsigner', 'command', 'tool_certledger');
        set_config('signcommand', "{$directory}/program", 'tool_certledger');
        set_config('signcertificates', "{$directory}/chain.pem", 'tool_certledger');
    }

    /**
     * Expects that the settings do not work.
     *
     * @param string $cause
     */
    private function assert_problem(string $cause): void {
        try {
            pdf_signer::test();
            $this->fail('No error');
        } catch (signature_exception $e) {
            $this->assertSame('error:signature', $e->errorcode);
            $this->assertStringContainsString($cause, $e->debuginfo);
        }
    }

    /**
     * A program signs, and the certificates come from a file.
     */
    public function test_command(): void {
        $this->resetAfterTest();
        $this->use_program('exec openssl dgst -sha256 -sign "$KEY"');
        $signer = signer::selected();
        $this->assertSame('Example Academy', $signer->certificate->name());
        $this->assertCount(1, $signer->chain);
        $this->assertSame(256, strlen($signer->sign('text')));
        pdf_signer::test();
    }

    /**
     * A program that fails, or signs something else, is an error.
     */
    public function test_command_failure(): void {
        $this->resetAfterTest();
        $this->use_program('echo broken >&2; exit 3');
        $this->assert_problem('Status 3: broken');
        $this->use_program('echo nothing');
        $this->assert_problem('does not match');
        $this->use_program('printf other | openssl dgst -sha256 -sign "$KEY"');
        $this->assert_problem('does not match');
        set_config('signcommand', '/does/not/exist', 'tool_certledger');
        $this->assert_problem('Not executable');
        file_put_contents(get_config('tool_certledger', 'signcertificates'), 'nothing');
        $this->assert_problem('no certificate');
        set_config('signcertificates', '/does/not/exist', 'tool_certledger');
        $this->assert_problem('Cannot be read');
    }

    /**
     * Problems with the .p12 file.
     */
    public function test_p12(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->assertNull(signer::selected());
        $this->assert_problem('not signed');
        $generator->sign_documents();
        pdf_signer::test();
        $this->mock_clock_with_frozen(time() + 400 * DAYSECS);
        $this->assert_problem('expired');
        set_config('p12password', '', 'tool_certledger');
        $this->assert_problem('cannot be opened');
    }
}
