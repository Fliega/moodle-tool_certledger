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

use tool_certledger\local\integration\delivery_exception;
use tool_certledger\local\integration\outbox;
use tool_certledger\local\oid4vci\metadata;
use tool_certledger\local\pades\signature_exception;
use tool_certledger\local\pades\time_stamp;
use tool_certledger\local\signing\issuer;
use tool_certledger\local\tenant\domain;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\tenant\domain::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\oid4vci\metadata::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\integration\transport::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\time_stamp::class)]
/**
 * Servers whose certificate nobody vouches for. All of them run on this computer.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\tenant\domain
 * @covers     \tool_certledger\local\oid4vci\metadata
 * @covers     \tool_certledger\local\integration\transport
 * @covers     \tool_certledger\local\pades\time_stamp
 */
final class certificate_test extends \advanced_testcase {
    /** @var resource|null The server. */
    private $process = null;
    /** @var array Its input and output. */
    private array $pipes = [];

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/filelib.php');
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    #[\Override]
    protected function tearDown(): void {
        global $CFG;
        @unlink("$CFG->dataroot/moodleorgca.crt");
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Start a server with a certificate that it has signed itself.
     *
     * @param string $answer What it answers. PORT stands for its port.
     * @return string Host and port.
     */
    private function start(string $answer): string {
        $file = $this->certificate_file();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($file, $certificate . $private);
        $command = [PHP_BINARY, __DIR__ . '/../fixtures/stub_server.php', $file, $answer];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        return '127.0.0.1:' . trim(fgets($this->pipes[1]));
    }

    /**
     * File with the certificate of the server.
     *
     * @return string
     */
    private function certificate_file(): string {
        return make_temp_directory('tool_certledger') . '/server.pem';
    }

    /**
     * Make the certificate known to Moodle, which looks for more authorities in this file.
     */
    private function trust(): void {
        global $CFG;
        copy($this->certificate_file(), "$CFG->dataroot/moodleorgca.crt");
    }

    /**
     * A domain goes into files for good only if browsers will open it without a warning.
     */
    public function test_domain(): void {
        $host = $this->start(json_encode(['id' => issuer::id()]));
        $this->assertFalse(domain::leads_here($host));
        $this->trust();
        $this->assertTrue(domain::leads_here($host));
    }

    /**
     * The test of the addresses for wallets is as strict as a wallet.
     */
    public function test_wallet_addresses(): void {
        global $CFG;
        $issuer = 'https://127.0.0.1:PORT/admin/tool/certledger/oid4vci.php';
        $CFG->wwwroot = 'https://' . $this->start(json_encode(['credential_issuer' => $issuer, 'issuer' => $issuer]));
        $this->assertSame(metadata::fixed_addresses()['credentials'], metadata::unreachable());
        $this->trust();
        $this->assertNull(metadata::unreachable());
    }

    /**
     * Connections send nothing to such a server, and the reason can be read.
     */
    public function test_connection(): void {
        $connection = $this->getDataGenerator()->get_plugin_generator('tool_certledger')->create_connection(
            ['url' => 'https://' . $this->start('{}') . '/hook']
        );
        $this->expectException(delivery_exception::class);
        $this->expectExceptionMessage('SSL certificate problem');
        outbox::test($connection);
    }

    /**
     * Neither does the password for the time stamps go there.
     */
    public function test_time_stamp(): void {
        set_config('tsaurl', 'https://' . $this->start('{}') . '/stamp', 'tool_certledger');
        $this->expectException(signature_exception::class);
        $this->expectExceptionMessage('SSL certificate problem');
        time_stamp::request('signature');
    }
}
