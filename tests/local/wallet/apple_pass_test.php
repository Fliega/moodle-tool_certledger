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

namespace tool_certledger\local\wallet;

use tool_certledger\local\ledger;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\apple_pass::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\apple_certificate::class)]
/**
 * Tests for passes for Apple Wallet.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\wallet\apple_pass
 * @covers     \tool_certledger\local\wallet\apple_certificate
 */
final class apple_pass_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without a certificate.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Reads the files in a pass.
     *
     * @param string $pass
     * @return string[] Contents by name
     */
    private function unzip(string $pass): array {
        $path = make_request_directory() . '/pass.zip';
        file_put_contents($path, $pass);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        return $files;
    }

    /**
     * The list has the hash of each file, and the signature belongs to the list.
     */
    public function test_pass(): void {
        $this->generator->use_apple_wallet();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Zoë', 'lastname' => 'Lovelace']);
        $templateid = $this->generator->create_template(['name' => 'Fire & safety', 'validitydays' => 10, 'gracedays' => 5]);
        $issue = $this->generator->create_credential(['templateid' => $templateid, 'userid' => $user->id]);
        $files = $this->unzip(apple_pass::make($issue));

        $manifest = json_decode($files['manifest.json'], true);
        $this->assertSame(['icon.png', 'icon@2x.png', 'icon@3x.png', 'pass.json'], $this->sorted(array_keys($manifest)));
        foreach ($manifest as $name => $hash) {
            $this->assertSame(sha1($files[$name]), $hash);
        }
        $this->assertSame(87, getimagesizefromstring($files['icon@3x.png'])[0]);

        $directory = make_request_directory();
        file_put_contents("{$directory}/data", $files['manifest.json']);
        file_put_contents("{$directory}/signature", $files['signature']);
        $flags = OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY;
        $verify = fn(): bool => openssl_cms_verify(
            "{$directory}/data",
            $flags,
            "{$directory}/certificates",
            [],
            null,
            null,
            null,
            "{$directory}/signature",
            OPENSSL_ENCODING_DER
        );
        $this->assertTrue($verify());
        file_put_contents("{$directory}/data", $files['manifest.json'] . ' ');
        $this->assertFalse($verify());
        while (openssl_error_string()) {
            continue;
        }

        $pass = json_decode($files['pass.json'], true);
        $this->assertSame(['pass.com.example.credentials', 'TEAM123456'], [$pass['passTypeIdentifier'], $pass['teamIdentifier']]);
        $this->assertSame('Zoë Lovelace', $pass['generic']['primaryFields'][0]['value']);
        $this->assertSame('Fire & safety', $pass['generic']['secondaryFields'][0]['value']);
        $this->assertStringContainsString($issue->code, $pass['barcodes'][0]['message']);
        $this->assertSame((int) $issue->graceuntil, strtotime($pass['expirationDate']));
        $this->assertSame('rgb(15, 108, 191)', $pass['backgroundColor']);
        $this->assertArrayHasKey('logoText', $pass);
    }

    /**
     * A tenant puts its logo and colour on the pass.
     */
    public function test_tenant(): void {
        $this->generator->use_apple_wallet();
        $tenantid = $this->generator->create_tenant(['color' => '#ffee00']);
        $this->generator->create_logo($tenantid);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $files = $this->unzip(apple_pass::make($this->generator->create_credential(['templateid' => $templateid])));
        $pass = json_decode($files['pass.json'], true);
        $this->assertSame('Example Academy', $pass['organizationName']);
        $this->assertArrayNotHasKey('logoText', $pass);
        $this->assertArrayNotHasKey('expirationDate', $pass);
        $this->assertSame(['rgb(255, 238, 0)', 'rgb(0, 0, 0)'], [$pass['backgroundColor'], $pass['foregroundColor']]);
        [$width, $height] = getimagesizefromstring($files['logo@2x.png']);
        $this->assertTrue($width === 320 || $height === 100);
    }

    /**
     * There is no pass for a credential that no longer counts.
     */
    public function test_revoked(): void {
        global $DB;
        $this->generator->use_apple_wallet();
        $issue = $this->generator->create_credential();
        ledger::revoke((int) $issue->id, 'error');
        $this->expectExceptionMessage(get_string('error:nowallet', 'tool_certledger'));
        apple_pass::make($DB->get_record(ledger::TABLE, ['id' => $issue->id]));
    }

    /**
     * What can be wrong with the files, and what administrators read about it.
     */
    public function test_problems(): void {
        $this->assertFalse(apple_certificate::is_enabled());
        $problem = function (): string {
            try {
                apple_certificate::from_settings()->sign('x');
            } catch (wallet_exception $e) {
                return $e->debuginfo;
            }
            return '';
        };
        $this->generator->use_apple_wallet();
        $this->assertSame('', $problem());

        $this->generator->use_apple_wallet(['subject' => []]);
        $this->assertStringContainsString('Pass Type ID', $problem());

        $this->generator->use_apple_wallet();
        $this->mock_clock_with_frozen(time() + 2 * YEARSECS);
        $this->assertStringContainsString('expired', $problem());

        set_config('applewwdrfile', '/does/not/exist', 'tool_certledger');
        $this->assertStringContainsString('/does/not/exist', $problem());

        set_config('applep12password', \core\encryption::encrypt('wrong'), 'tool_certledger');
        $this->assertStringContainsString('cannot be opened', $problem());
    }

    /**
     * The intermediate certificate can be a file of its own, as Apple offers it.
     */
    public function test_intermediate_certificate(): void {
        $this->generator->use_apple_wallet();
        openssl_pkcs12_read(file_get_contents(get_config('tool_certledger', 'applep12file')), $parts, 'secret');
        $directory = make_request_directory();
        openssl_pkcs12_export($parts['cert'], $alone, $parts['pkey'], 'secret');
        file_put_contents("{$directory}/alone.p12", $alone);
        set_config('applep12file', "{$directory}/alone.p12", 'tool_certledger');
        try {
            apple_certificate::from_settings();
            $this->fail('The intermediate certificate was not missed.');
        } catch (wallet_exception $e) {
            $this->assertStringContainsString('WWDR', $e->debuginfo);
        }
        $authority = \tool_certledger\local\pades\certificate::from_pem($parts['extracerts'][0])[0];
        set_config('applewwdrfile', "{$directory}/wwdr", 'tool_certledger');
        foreach ([$authority->der, $authority->pem()] as $content) {
            file_put_contents("{$directory}/wwdr", $content);
            $this->assertNotSame('', apple_certificate::from_settings()->sign('x'));
        }
    }

    /**
     * Sorts a list.
     *
     * @param string[] $list
     * @return string[]
     */
    private function sorted(array $list): array {
        sort($list);
        return $list;
    }
}
