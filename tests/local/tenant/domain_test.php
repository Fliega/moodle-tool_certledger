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

namespace tool_certledger\local\tenant;

use tool_certledger\local\signing\issuer;
use tool_certledger\form\tenant_form;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\tenant\domain::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\form\tenant_form::class)]
/**
 * Tests for domains of tenants.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\tenant\domain
 * @covers     \tool_certledger\form\tenant_form
 */
final class domain_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without tenants.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Names of hosts and what is not one.
     *
     * @return array
     */
    public static function domain_provider(): array {
        return [
            'domain' => ['example.com', true],
            'several parts' => ['my-certs.a1.example.com', true],
            'international' => ['xn--bcher-kva.example', true],
            'one part' => ['localhost', false],
            'address' => ['192.168.1.1', false],
            'protocol' => ['https://example.com', false],
            'port' => ['example.com:8080', false],
            'path' => ['example.com/a', false],
            'user' => ['a@example.com', false],
            'hyphen' => ['-a.example.com', false],
            'line break' => ["example.com\n", false],
            'too long' => [str_repeat('abcdefgh.', 30) . 'com', false],
        ];
    }

    /**
     * Only names of hosts are accepted.
     *
     * @dataProvider domain_provider
     * @param string $domain
     * @param bool $valid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('domain_provider')]
    public function test_is_valid(string $domain, bool $valid): void {
        $this->assertSame($valid, domain::is_valid($domain));
    }

    /**
     * Only an answer of this very site counts.
     */
    public function test_leads_here(): void {
        foreach ([json_encode(['id' => issuer::id()]), '{"id":"https://other.example"}', '<html></html>', ''] as $i => $answer) {
            \curl::mock_response($answer);
            $this->assertSame($i === 0, domain::leads_here('example.com'));
        }
    }

    /**
     * The form checks a new domain, but not one that is already in use.
     */
    public function test_form(): void {
        $this->setAdminUser();
        $data = [
            'id' => 0,
            'name' => 'Example Academy',
            'url' => 'https://example.com',
            'color' => '#0F6CBF',
            'domain' => ' Example.com ',
            'logo' => file_get_unused_draft_itemid(),
        ];
        $form = new tenant_form(null, ['domain' => 'example.com']);
        $this->assertSame([], $form->validation($data, []));

        $form = new tenant_form(null, ['domain' => '']);
        \curl::mock_response('');
        $this->assertSame(['domain'], array_keys($form->validation($data, [])));
        \curl::mock_response(json_encode(['id' => issuer::id()]));
        $this->assertSame([], $form->validation($data, []));

        $bad = ['url' => 'javascript:alert(1)', 'color' => 'red;x:y', 'domain' => 'a b'] + $data;
        $this->assertEqualsCanonicalizing(['url', 'color', 'domain'], array_keys($form->validation($bad, [])));
    }
}
