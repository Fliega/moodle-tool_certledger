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

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\google_pass::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\wallet\settings_file::class)]
/**
 * Tests for passes for Google Wallet.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\wallet\google_pass
 * @covers     \tool_certledger\local\wallet\settings_file
 */
final class google_pass_test extends \advanced_testcase {
    /**
     * The link has the whole pass, signed by the account, and is not too long for browsers.
     */
    public function test_url(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $this->assertFalse(google_pass::is_enabled());
        $public = $generator->use_google_wallet();
        $this->assertTrue(google_pass::is_enabled());
        $issue = $generator->create_credential([
            'templateid' => $generator->create_template(['name' => str_repeat('Fire ', 40), 'validitydays' => 10]),
            'userid' => $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace'])->id,
        ]);
        $url = google_pass::url($issue)->out(false);
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $url);
        $token = basename($url);
        $this->assertLessThan(1800, strlen($token));

        $claims = JWT::decode($token, new Key($public, 'RS256'));
        $this->assertSame(['wallet@example.com', 'google', 'savetowallet'], [$claims->iss, $claims->aud, $claims->typ]);
        $object = $claims->payload->genericObjects[0];
        $this->assertSame($claims->payload->genericClasses[0]->id, $object->classId);
        $this->assertSame("3388000000012345678.{$issue->code}", $object->id);
        $this->assertSame('Ada Lovelace', $object->textModulesData[0]->body);
        $this->assertSame(80, strlen($object->header->defaultValue->value));
        $this->assertSame((int) $issue->timeexpires, strtotime($object->validTimeInterval->end->date));
        $this->assertObjectNotHasProperty('logo', $object);
    }

    /**
     * What can be wrong with the key.
     */
    public function test_problems(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('tool_certledger')->use_google_wallet();
        $this->assertSame('wallet@example.com', google_pass::test());
        $path = get_config('tool_certledger', 'googlekeyfile');
        $contents = ['text', '{"client_email":"a"}', '{"client_email":"a","private_key":"b"}', null];
        foreach ($contents as $content) {
            $content === null ? unlink($path) : file_put_contents($path, $content);
            try {
                google_pass::test();
                $this->fail('A wrong key was accepted.');
            } catch (wallet_exception $e) {
                $this->assertNotEmpty($e->debuginfo);
            }
        }
    }
}
