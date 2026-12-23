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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\pdf_signer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\pdf_structure::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\signed_pdf::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\signature::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\signed_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\cms::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\certificate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pades\time_stamp::class)]
/**
 * Tests for signing PDF files and checking signatures.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\pades\pdf_signer
 * @covers     \tool_certledger\local\pades\pdf_structure
 * @covers     \tool_certledger\local\pades\signed_pdf
 * @covers     \tool_certledger\local\pades\signature
 * @covers     \tool_certledger\local\pades\signed_data
 * @covers     \tool_certledger\local\pades\cms
 * @covers     \tool_certledger\local\pades\certificate
 * @covers     \tool_certledger\local\pades\time_stamp
 */
final class pdf_signer_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with a site that signs.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * A small file as TCPDF, Chromium or WeasyPrint write it.
     *
     * @param string $page More entries for the page
     * @param string $catalog More entries for the root
     * @param string $trailer More entries for the end
     * @return string
     */
    private static function pdf(string $page = '', string $catalog = '', string $trailer = ''): string {
        $objects = [
            "<</Type /Catalog\n/Pages 2 0 R{$catalog}>>",
            '<</Type /Pages /Count 1 /Kids [3 0 R]>>',
            '<</Type /Pages /Parent 2 0 R /Count 1 /Kids [ 4 0 R ]>>',
            "<</Type /Page /Parent 3 0 R /MediaBox [0 0 200 100]{$page}>>",
        ];
        $pdf = "%PDF-1.4\n";
        $table = "xref\n0 5\n0000000000 65535 f \n";
        foreach ($objects as $i => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $i + 1 . " 0 obj\n{$object}\nendobj\n";
        }
        return $pdf . $table . "trailer\n<</Size 5\n/Root 1 0 R{$trailer}>>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
    }

    /**
     * Signs with a new key.
     *
     * @param string $pdf
     * @param int $type
     * @return signed_pdf
     */
    private function sign(string $pdf, int $type = OPENSSL_KEYTYPE_RSA): signed_pdf {
        $this->generator->sign_documents($this->generator->create_p12('Example Academy', ['type' => $type]));
        return pdf_signer::apply($pdf);
    }

    /**
     * RSA and elliptic curves.
     *
     * @return array
     */
    public static function key_provider(): array {
        return ['RSA' => [OPENSSL_KEYTYPE_RSA], 'EC' => [OPENSSL_KEYTYPE_EC]];
    }

    /**
     * The file stays as it is and gets a signature that covers all of it.
     *
     * @dataProvider key_provider
     * @param int $type
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('key_provider')]
    public function test_sign(int $type): void {
        $signed = $this->sign(self::pdf(), $type);
        $this->assertStringStartsWith(self::pdf(), $signed->content);
        $this->assertSame('Example Academy', $signed->certificate->name());
        $this->assertSame('Example CA', $signed->certificate->issuer());
        $this->assertSame(['certificate' => $signed->certificate->fingerprint()], $signed->details());
        $this->assertStringContainsString('/SubFilter /ETSI.CAdES.detached', $signed->content);
        $this->assertStringContainsString('/Version /1.7', $signed->content);

        [$signature] = signature::read_all($signed->content);
        $this->assertTrue($signature->is_valid());
        $this->assertTrue($signature->complete);
        $this->assertNull($signature->timestamp);
        $this->assertFalse($signature->badtimestamp);
    }

    /**
     * The new table leads to every object.
     */
    public function test_table(): void {
        $content = $this->sign(self::pdf("\n/Annots [9 0 R]", '', '/Info 4 0 R /ID [<AB> <CD>]'))->content;
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $content, $match));
        $table = substr($content, (int) $match[1]);
        $this->assertSame(5, preg_match_all('/^(\d+) 1\n(\d{10}) 00000 n $/m', $table, $entries, PREG_SET_ORDER));
        foreach ($entries as [, $number, $offset]) {
            $this->assertStringStartsWith("{$number} 0 obj\n", substr($content, (int) $offset));
        }
        $this->assertStringContainsString('/Annots [6 0 R 9 0 R]', $content);
        $this->assertStringContainsString('/Info 4 0 R /ID [<AB> <', $table);
        $this->assertStringContainsString('/Size 8 ', $table);
    }

    /**
     * Any change is noticed, also one after the signature.
     */
    public function test_changes(): void {
        $content = $this->sign(self::pdf())->content;
        [$signature] = signature::read_all(str_replace('[0 0 200 100]', '[0 0 200 101]', $content));
        $this->assertSame(signature::BROKEN, $signature->state);

        [$signature] = signature::read_all($content . "7 0 obj\n<<>>\nendobj\n%%EOF\n");
        $this->assertSame(signature::VALID, $signature->state);
        $this->assertFalse($signature->complete);

        // Moving the border of the signed range hides nothing.
        preg_match('/\/ByteRange \[0 (\d+) (\d+) (\d+)/', $content, $range);
        $moved = str_replace("0 {$range[1]} {$range[2]} ", '0 ' . ($range[1] - 1) . " {$range[2]} ", $content);
        [$signature] = signature::read_all($moved);
        $this->assertSame(signature::BROKEN, $signature->state);
        $this->assertSame([], signature::read_all(self::pdf()));
    }

    /**
     * Words that look like a signature are none, and nonsense does no harm.
     */
    public function test_fake(): void {
        $states = fn(string $pdf): array => array_column(signature::read_all($pdf), 'state');
        $this->assertSame([], $states('/Type /Sig /SubFilter /adbe.pkcs7.detached'));
        $this->assertSame([signature::BROKEN], $states('/ByteRange [0 5 9 1]'));
        $this->assertSame([signature::BROKEN], $states('/ByteRange [0 9999999999 9999999999 9999999999]'));
        $this->assertSame([signature::UNKNOWN], $states('/ByteRange [0 22 28 0]<3000>'));
        $this->assertCount(10, $states(str_repeat('/ByteRange [0 5 9 1]', 20)));

        // Certificate of someone else in place of the own one.
        $content = $this->sign(self::pdf())->content;
        $other = $this->sign(self::pdf())->certificate;
        $own = signature::read_all($content)[0]->certificate;
        $length = min(strlen($own->der), strlen($other->der));
        $swapped = str_replace(bin2hex(substr($own->der, 0, $length)), bin2hex(substr($other->der, 0, $length)), $content);
        $this->assertNotSame($content, $swapped);
        $this->assertNotContains(signature::VALID, $states($swapped));
    }

    /**
     * Space for the signature, and what is expected.
     *
     * @return array
     */
    public static function length_provider(): array {
        return [
            'large' => [250 * 1024, signature::VALID],
            'too large' => [257 * 1024, signature::UNKNOWN],
        ];
    }

    /**
     * Very large signatures are not read, because the file can come from anyone.
     *
     * @dataProvider length_provider
     * @param int $length Bytes
     * @param string $state
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('length_provider')]
    public function test_length(int $length, string $state): void {
        $this->generator->sign_documents($this->generator->create_p12('Example Academy'));
        [$before, $after] = ['%PDF-1.7 /ByteRange [', '%%EOF'];
        $start = strlen($before) + 42;
        $end = $start + 2 * $length + 2;
        $before .= str_pad("0 {$start} {$end} " . strlen($after), 40) . '] ';
        $signature = bin2hex(cms::make(signer::selected(), hash('sha256', $before . $after, true), null));
        $content = $before . '<' . str_pad($signature, 2 * $length, '0') . '>' . $after;

        $signatures = signature::read_all($content);
        $this->assertSame([$state], array_column($signatures, 'state'));
        $this->assertTrue($signatures[0]->complete);
    }

    /**
     * With a time stamp.
     */
    public function test_time_stamp(): void {
        $this->mock_clock_with_frozen(time() + 100);
        $this->generator->use_time_stamps();
        $signed = $this->sign(self::pdf());
        $this->assertSame(\core\di::get(\core\clock::class)->time(), $signed->timestamp->time);
        $this->assertSame('Example TSA', $signed->timestamp->authority);
        $this->assertSame(['certificate', 'timestamp'], array_keys($signed->details()));
        pdf_signer::test();
    }

    /**
     * Time stamps that must not be used.
     *
     * @return array
     */
    public static function wrong_time_stamp_provider(): array {
        return [
            'other signature' => ['imprint', der::sequence(der::algorithm(cms::SHA256), der::octets(str_repeat('x', 32)))],
            'other hash function' => ['imprint', der::sequence(der::algorithm('1.3.14.3.2.26'), der::octets('x'))],
            'other request' => ['nonce', der::integer("\7")],
            'certificate not valid then' => ['time', der::element(der::TIME, '19990101000000Z')],
            'no time' => ['time', der::element(der::TIME, 'yesterday')],
            'other purpose' => ['', '', 'emailProtection'],
        ];
    }

    /**
     * Without a valid time stamp nothing is signed.
     *
     * @dataProvider wrong_time_stamp_provider
     * @param string $field
     * @param string $value
     * @param string $usage
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrong_time_stamp_provider')]
    public function test_wrong_time_stamp(string $field, string $value, string $usage = 'timeStamping'): void {
        $change = fn(array $fields): array => array_replace($fields, $field ? [$field => $value] : []);
        $this->generator->use_time_stamps($change, $usage);
        $this->expectException(signature_exception::class);
        $this->sign(self::pdf());
    }

    /**
     * An authority that cannot be reached or refuses is an error.
     */
    public function test_no_time_stamp(): void {
        set_config('tsaurl', 'http://192.0.2.1/tsa', 'tool_certledger');
        set_config('tsauser', 'ada', 'tool_certledger');
        set_config('tsapassword', \core\encryption::encrypt('pw'), 'tool_certledger');
        $sent = [];
        ['mock' => $mock] = $this->get_mocked_http_client($sent);
        $mock->append(new \GuzzleHttp\Psr7\Response(500));
        $mock->append(new \GuzzleHttp\Psr7\Response(200, [], der::sequence(der::sequence(der::integer("\2")))));
        $mock->append(new \GuzzleHttp\Psr7\Response(200, [], '<html>'));
        foreach (['500', 'refused with status 02', 'cannot be read'] as $cause) {
            try {
                $this->sign(self::pdf());
                $this->fail('Signed');
            } catch (signature_exception $e) {
                $this->assertStringContainsString($cause, $e->debuginfo);
            }
        }
        $this->assertSame('Basic ' . base64_encode('ada:pw'), $sent[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame('application/timestamp-query', $sent[0]['request']->getHeaderLine('Content-Type'));
    }

    /**
     * Files to which no signature can be added.
     *
     * @return array
     */
    public static function unsuitable_provider(): array {
        return [
            'cut off' => [substr(self::pdf(), 0, -20)],
            'no table' => ["%PDF-1.5\n1 0 obj\n<<>>\nendobj\nstartxref\n9\n%%EOF\n"],
            'encrypted' => [self::pdf('', '', '/Encrypt 4 0 R')],
            'saved twice' => [self::pdf('', '', '/Prev 9')],
            'form' => [self::pdf('', '/AcroForm 4 0 R')],
            'annotations elsewhere' => [self::pdf('/Annots 4 0 R')],
        ];
    }

    /**
     * Files to which no signature can be added are an error.
     *
     * @dataProvider unsuitable_provider
     * @param string $pdf
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unsuitable_provider')]
    public function test_unsuitable(string $pdf): void {
        $this->expectException(signature_exception::class);
        $this->sign($pdf);
    }
}
