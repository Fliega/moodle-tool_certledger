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

namespace tool_certledger\local\pdf;

use tool_certledger\local\design;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\layout::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\html_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\command_renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\chromium_renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\pdf\weasyprint_renderer::class)]
/**
 * Tests for the page and the programs that draw it.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\pdf\layout
 * @covers     \tool_certledger\local\pdf\html_page
 * @covers     \tool_certledger\local\pdf\renderer
 * @covers     \tool_certledger\local\pdf\command_renderer
 * @covers     \tool_certledger\local\pdf\chromium_renderer
 * @covers     \tool_certledger\local\pdf\weasyprint_renderer
 */
final class renderer_test extends \advanced_testcase {
    /**
     * A page with the default design.
     *
     * @param string $recipient
     * @param int $print 1 for crop marks
     * @return layout
     */
    private static function layout(string $recipient = 'Ada Lovelace', int $print = 0): layout {
        $payload = (object) [
            'code' => str_repeat('a', 32),
            'issued' => 1798000000,
            'expires' => 0,
            'issuer' => (object) ['name' => 'Academy'],
            'template' => (object) ['name' => 'Fire & safety', 'description' => '{code}', 'credits' => '1.50'],
        ];
        return new layout(design::default(), [], $payload, $recipient, (bool) $print);
    }

    /**
     * Writes a program for a test and selects it.
     *
     * @param string $renderer
     * @param string $script
     */
    private function use_program(string $renderer, string $script): void {
        $this->resetAfterTest();
        $path = make_request_directory() . '/program';
        file_put_contents($path, "#!/bin/sh\n{$script}\n");
        chmod($path, 0700);
        set_config('renderer', $renderer, 'tool_certledger');
        set_config("{$renderer}path", $path, 'tool_certledger');
    }

    /**
     * Fields are filled in once, so that a value cannot contain another field.
     */
    public function test_fields(): void {
        $texts = array_column(self::layout('{issuer}')->elements(), 'text');
        $this->assertContains('{issuer}', $texts);
        $this->assertContains('{code}', $texts);
        $this->assertContains('Fire & safety', $texts);
        $this->assertStringContainsString(get_string('never'), implode(' ', $texts));
    }

    /**
     * Long names get a smaller font, short ones do not.
     */
    public function test_fit(): void {
        $size = fn(string $name): int => array_column(self::layout($name)->elements(), 'size', 'text')[$name];
        $this->assertSame(34, $size('Ada Lovelace'));
        $long = $size(str_repeat('Wolfeschlegelsteinhausen ', 6));
        $this->assertLessThan(34, $long);
        $this->assertGreaterThan(4, $long);
    }

    /**
     * With crop marks everything moves by the margin.
     */
    public function test_print(): void {
        $page = self::layout();
        $print = self::layout('Ada Lovelace', 1);
        $this->assertSame([2970, 2100], $page->sheet());
        $this->assertSame([3130, 2260], $print->sheet());
        $this->assertSame($page->elements()[0]['x'] + 80, $print->elements()[0]['x']);
    }

    /**
     * The HTML file contains no code from texts and loads nothing.
     */
    public function test_html(): void {
        $html = html_page::build(self::layout('<img src="http://example.com/x">'));
        $this->assertStringContainsString('Fire &amp; safety', $html);
        $this->assertStringNotContainsString('<img src="http', $html);
        $this->assertStringContainsString("default-src 'none'", $html);
        $this->assertStringContainsString('size: 297.0mm 210.0mm', $html);
    }

    /**
     * Both programs get a file and write one.
     */
    public function test_programs(): void {
        $this->assertInstanceOf(tcpdf_renderer::class, renderer::selected());
        $this->use_program('weasyprint', 'printf %%PDF- > "$2"; cat "$1" >> "$2"');
        $this->assertStringContainsString('Ada Lovelace', renderer::selected()->render(self::layout()));

        $script = 'for a in "$@"; do case "$a" in --print-to-pdf=*) out="${a#*=}";; file://*) in="${a#file://}";; esac; done
            printf %%PDF- > "$out"; cat "$in" >> "$out"';
        $this->use_program('chromium', $script);
        $this->assertStringContainsString('Ada Lovelace', renderer::selected()->render(self::layout()));
    }

    /**
     * Programs that do not work.
     *
     * @return array
     */
    public static function failure_provider(): array {
        return [
            'status' => ['echo broken; exit 3', 'Status 3: broken'],
            'no file' => ['exit 0', 'No PDF'],
            'something else' => ['echo text > "$2"', 'No PDF'],
        ];
    }

    /**
     * A failure is an error, never another kind of document.
     *
     * @dataProvider failure_provider
     * @param string $script
     * @param string $message
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failure_provider')]
    public function test_failure(string $script, string $message): void {
        $this->use_program('weasyprint', $script);
        try {
            renderer::selected()->render(self::layout());
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:renderer', $e->errorcode);
            $this->assertStringContainsString($message, $e->debuginfo);
        }
    }

    /**
     * A program that hangs is stopped, and one that is missing is reported.
     */
    public function test_timeout_and_missing(): void {
        $this->use_program('weasyprint', 'exec sleep 30');
        $renderer = new class extends weasyprint_renderer {
            /** @var int */
            protected const TIMEOUT = 1;
        };
        $start = microtime(true);
        try {
            $renderer->render(self::layout());
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('Timeout', $e->debuginfo);
            $this->assertLessThan(10, microtime(true) - $start);
        }
        set_config('weasyprintpath', '/does/not/exist', 'tool_certledger');
        $this->expectExceptionMessage(get_string('error:renderer', 'tool_certledger'));
        renderer::selected()->render(self::layout());
    }
}
