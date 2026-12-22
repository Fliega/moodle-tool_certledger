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

use tool_certledger\local\canonical_json;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\data_integrity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\signing_key::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\signing\encoder::class)]
/**
 * Tests for signatures inside a credential, with the example of the W3C (vc-di-eddsa, B.3).
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\signing\data_integrity
 * @covers     \tool_certledger\local\signing\signing_key
 * @covers     \tool_certledger\local\signing\encoder
 */
final class data_integrity_test extends \advanced_testcase {
    /**
     * Key, credential and time of the example give exactly the published signature.
     */
    public function test_w3c_example(): void {
        $this->resetAfterTest();
        $seed = hex2bin('c96ef9ea10c5e414c471723aff9de72c35fa5b70fae97e8832ecac7d2e2b8ed6');
        $key = signing_key::from_ed25519(sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed)));
        $multikey = 'z6MkrJVnaZkeFzdQyMZu1cgjg7k1pZZ6pvBQ7XJPt4swbTQ2';
        $this->assertSame($multikey, $key->multikey());

        $document = [
            '@context' => ['https://www.w3.org/ns/credentials/v2', 'https://www.w3.org/ns/credentials/examples/v2'],
            'id' => 'urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33',
            'type' => ['VerifiableCredential', 'AlumniCredential'],
            'name' => 'Alumni Credential',
            'description' => 'A minimum viable example of an Alumni Credential.',
            'issuer' => 'https://vc.example/issuers/5678',
            'validFrom' => '2023-01-01T00:00:00Z',
            'credentialSubject' => ['id' => 'did:example:abcdefgh', 'alumniOf' => 'The School of Examples'],
        ];
        $this->assertSame(
            '59b7cb6251b8991add1ce0bc83107e3db9dbbab5bd2c28f687db1a03abc92f19',
            hash('sha256', canonical_json::encode($document))
        );
        $time = gmmktime(23, 36, 38, 2, 24, 2023);
        $signed = data_integrity::sign($document, $key, "did:key:{$multikey}#{$multikey}", $time);
        $this->assertSame(
            'z2HnFSSPPBzR36zdDgK8PbEHeXbR56YF24jwMpt3R1eHXQzJDMWS93FCzpvJpwTWd3GAVFuUfjoJdcnTMuVor51aX',
            $signed['proof']['proofValue']
        );
    }
}
