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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\design::class)]
/**
 * Tests for reading designs.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\design
 */
final class design_test extends \advanced_testcase {
    /**
     * Every default design is valid, fits on its page and has one stored form.
     */
    public function test_default(): void {
        foreach (design::FORMATS as $format => [$width, $height]) {
            $design = design::default($format);
            $this->assertSame([$width, $height], $design->size());
            $this->assertSame($design->to_json(), design::from_json($design->to_json())->to_json());
            $this->assertEquals($design, design::from_stored($design->to_json()));
            foreach ($design->data['elements'] as $element) {
                $this->assertLessThanOrEqual($width + design::BLEED, $element['x'] + $element['width']);
                $this->assertLessThanOrEqual($height + design::BLEED, $element['y'] + $element['height']);
            }
        }
    }

    /**
     * Unknown properties and control characters are dropped, images are listed with their hashes.
     */
    public function test_from_json(): void {
        $data = design::default()->data;
        $data['script'] = 'x';
        $data['background']['image'] = 'b.png';
        $data['elements'] = [
            ['onclick' => 'x', 'text' => "a\r\nb\x07"] + $data['elements'][1],
            ['type' => 'qr', 'x' => 0, 'y' => 0, 'width' => 200, 'height' => 5],
            ['type' => 'image', 'x' => 0, 'y' => 0, 'width' => 200, 'height' => 5, 'file' => 'a.png'],
        ];
        $clean = design::from_json(json_encode($data), ['b.png' => 'hash b', 'a.png' => 'hash a'])->data;
        $this->assertSame(['format', 'background', 'elements', 'images'], array_keys($clean));
        $this->assertArrayNotHasKey('onclick', $clean['elements'][0]);
        $this->assertSame("a\nb", $clean['elements'][0]['text']);
        $this->assertSame(200, $clean['elements'][1]['height']);
        $this->assertSame(['a.png', 'b.png'], array_column($clean['images'], 'name'));
    }

    /**
     * Designs that are refused.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        $text = ['type' => 'text', 'x' => 0, 'y' => 0, 'width' => 9, 'height' => 9, 'text' => '', 'font' => 'sans', 'size' => 9,
            'align' => 'left', 'color' => '#000000'];
        return [
            'no element' => [['elements' => 'x']],
            'unknown format' => [['format' => 'a0']],
            'unknown type' => [['elements' => [['type' => 'script'] + $text]]],
            'fraction' => [['elements' => [['x' => 1.5] + $text]]],
            'far away' => [['elements' => [['x' => 99999] + $text]]],
            'colour with code' => [['elements' => [['color' => '#000000;x'] + $text]]],
            'colour with line break' => [['elements' => [['color' => "#000000\n"] + $text]]],
            'unknown font' => [['elements' => [['font' => 'x'] + $text]]],
            'too long' => [['elements' => [['text' => str_repeat('x', 2001)] + $text]], 'error:designtext'],
            'too many' => [['elements' => array_fill(0, 101, $text)]],
            'missing image' => [['background' => ['color' => '#ffffff', 'image' => 'x.png']], 'error:designimage'],
        ];
    }

    /**
     * Anything else is refused.
     *
     * @dataProvider invalid_provider
     * @param array $change
     * @param string $error
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid(array $change, string $error = 'error:design'): void {
        try {
            design::from_json(json_encode($change + design::default()->data));
            $this->fail('Accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }
}
