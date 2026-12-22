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

use tool_certledger\local\signing\key_store;
use tool_certledger\local\signing\open_badge;
use tool_certledger\local\signing\sd_jwt;
use tool_certledger\output\credential_result;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\frameworks::class)]
/**
 * Tests for terms from ESCO and the EQF.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\frameworks
 */
final class frameworks_test extends \advanced_testcase {
    /** @var string */
    private const SKILL = 'http://data.europa.eu/esco/skill/0a1b2c3d-1111-2222-3333-444455556666';

    /**
     * Lines are cleaned, and terms that occur twice are merged.
     */
    public function test_clean(): void {
        $secure = str_replace('http:', 'https:', self::SKILL);
        $text = "  {$secure}   fire safety regulations \r\n\n" . self::SKILL . " fire safety\n"
            . "http://data.europa.eu/esco/isco/C5411 Firefighters";
        $expected = self::SKILL . " fire safety\nhttp://data.europa.eu/esco/isco/C5411 Firefighters";
        $this->assertSame($expected, frameworks::clean($text));
        $this->assertNull(frameworks::clean(" \n"));
        $this->assertSame([], frameworks::parse(null));
    }

    /**
     * Lines that are refused.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'no name' => [self::SKILL],
            'no address' => ['fire safety'],
            'other site' => ['https://example.com/esco/skill/1 fire safety'],
            'page of the portal' => ['https://esco.ec.europa.eu/en/classification/skill?uri=' . self::SKILL . ' fire safety'],
            'script' => ['javascript:alert(1)//data.europa.eu/esco/skill/1 fire safety'],
            'long name' => [self::SKILL . ' ' . str_repeat('a', 256)],
        ];
    }

    /**
     * Anything else is refused.
     *
     * @dataProvider invalid_provider
     * @param string $line
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid(string $line): void {
        $this->expectException(\UnexpectedValueException::class);
        frameworks::parse($line);
    }

    /**
     * Terms are frozen in the credential, shown to the public and part of signed files.
     */
    public function test_credential(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $templateid = $generator->create_template(['skills' => self::SKILL . ' fire safety', 'eqflevel' => 4]);
        $issue = $generator->create_credential(['templateid' => $templateid]);
        template_manager::save((object) ['id' => $templateid, 'skills' => '', 'eqflevel' => 0]);
        $this->assertTrue(verifier::is_intact($issue));

        $result = credential_result::export($issue);
        $this->assertSame([['name' => 'fire safety', 'uri' => self::SKILL]], $result['skills']);
        $this->assertSame(4, $result['eqf']);

        key_store::replace();
        $badge = json_decode(open_badge::json($issue), true);
        $alignments = $badge['credentialSubject']['achievement']['alignment'];
        $this->assertSame([self::SKILL, 'http://data.europa.eu/snb/eqf/4'], array_column($alignments, 'targetUrl'));
        $this->assertSame(['fire safety', 'EQF level 4'], array_column($alignments, 'targetName'));
        $claims = json_decode(base64_decode(strtr(explode('.', sd_jwt::make($issue, []))[1], '-_', '+/')), true);
        $this->assertCount(2, $claims['achievement']['alignment']);

        $plain = $generator->create_credential(['templateid' => $templateid]);
        $this->assertFalse(credential_result::export($plain)['hasskills']);
        $badge = json_decode(open_badge::json($plain), true);
        $this->assertArrayNotHasKey('alignment', $badge['credentialSubject']['achievement']);
    }

    /**
     * Credentials from before this version have no terms.
     */
    public function test_older_payload(): void {
        $this->assertSame([], frameworks::alignments((object) ['name' => 'Fire safety']));
    }
}
