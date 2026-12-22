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
use tool_certledger\local\sharing;

/**
 * A page with everything filled in. A renderer only has to draw it.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class layout {
    /** @var int Room around the finished page for bleed and crop marks */
    private const MARGIN = 80;

    /** @var int Smallest font size in points */
    private const MIN_SIZE = 4;

    /** @var string[] Fonts of TCPDF */
    public const FONTS = ['sans' => 'freesans', 'serif' => 'freeserif', 'mono' => 'freemono'];

    /** @var string */
    public readonly string $title;

    /** @var string */
    public readonly string $issuer;

    /** @var int Room around the finished page */
    public readonly int $margin;

    /** @var string[] Values by field */
    private readonly array $values;

    /** @var string Address in the QR code */
    private readonly string $url;

    /** @var string[] Content of the images by name */
    private array $images = [];

    /** @var page|null To measure text */
    private ?page $ruler = null;

    /**
     * Constructor.
     *
     * @param design $design
     * @param \stored_file[] $images
     * @param \stdClass $payload
     * @param string $recipient
     * @param bool $print With bleed and crop marks
     * @throws \moodle_exception If an image was changed
     */
    public function __construct(
        /** @var design */
        private readonly design $design,
        array $images,
        \stdClass $payload,
        string $recipient,
        bool $print,
    ) {
        $this->title = self::plain($payload->template->name);
        $this->issuer = self::plain($payload->issuer->name);
        $this->margin = $print ? self::MARGIN : 0;
        $this->url = sharing::public_url($payload->code, $payload->issuer->tenant ?? 0)->out(false);
        $this->values = self::values($payload, $recipient);
        foreach ($design->data['images'] as ['name' => $name, 'sha256' => $hash]) {
            $content = isset($images[$name]) ? $images[$name]->get_content() : '';
            if (hash('sha256', $content) !== $hash) {
                throw new \moodle_exception('error:designchanged', 'tool_certledger');
            }
            $this->images[$name] = $content;
        }
    }

    /**
     * What stands in place of the fields.
     *
     * @param \stdClass $payload
     * @param string $recipient
     * @return string[]
     */
    public static function values(\stdClass $payload, string $recipient): array {
        return [
            '{recipient}' => $recipient,
            '{credential}' => self::plain($payload->template->name),
            '{description}' => $payload->template->description,
            '{issuer}' => self::plain($payload->issuer->name),
            '{issued}' => self::date($payload->issued),
            '{expires}' => $payload->expires ? self::date($payload->expires) : get_string('never'),
            '{credits}' => format_float((float) $payload->template->credits, 2, true, true),
            '{code}' => $payload->code,
        ];
    }

    /**
     * Width and height of the sheet.
     *
     * @return int[]
     */
    public function sheet(): array {
        return array_map(fn(int $length): int => $length + 2 * $this->margin, $this->design->size());
    }

    /**
     * What to draw, from back to front. Positions are those on the sheet.
     *
     * @return array[]
     */
    public function elements(): array {
        $elements = [...$this->background(), ...array_map($this->fill_in(...), $this->design->data['elements'])];
        $elements = array_map(fn(array $element): array => [
            'x' => $element['x'] + $this->margin,
            'y' => $element['y'] + $this->margin,
        ] + $element, $elements);
        return [...$elements, ...$this->marks()];
    }

    /**
     * The background, as elements. With bleed it is larger than the page.
     *
     * @return array[]
     */
    private function background(): array {
        $bleed = $this->margin ? design::BLEED : 0;
        [$width, $height] = $this->design->size();
        $area = ['x' => -$bleed, 'y' => -$bleed, 'width' => $width + 2 * $bleed, 'height' => $height + 2 * $bleed];
        ['color' => $color, 'image' => $image] = $this->design->data['background'];
        $elements = [];
        if ($color !== '#ffffff') {
            $elements[] = $area + self::box($color);
        }
        if ($image !== '') {
            $elements[] = $area + ['type' => 'image', 'stretch' => true, 'content' => $this->images[$image]];
        }
        return $elements;
    }

    /**
     * Fills in an element.
     *
     * @param array $element
     * @return array
     */
    private function fill_in(array $element): array {
        return match ($element['type']) {
            'text' => $this->fit(['text' => strtr($element['text'], $this->values)] + $element),
            'image' => $element + ['stretch' => false, 'content' => $this->images[$element['file']]],
            'qr' => $element + ['url' => $this->url],
            default => $element,
        };
    }

    /**
     * Makes the font smaller until the text fits, as a long name must not be cut off.
     *
     * @param array $element
     * @return array
     */
    private function fit(array $element): array {
        $this->ruler ??= new page();
        while ($element['size'] > self::MIN_SIZE && $this->ruler->text_height($element) > $element['height'] / 10) {
            $element['size']--;
        }
        return $element;
    }

    /**
     * Everything outside of the bleed in white, in case an element sticks out, and two lines at every corner.
     *
     * @return array[]
     */
    private function marks(): array {
        if (!$this->margin) {
            return [];
        }
        [$width, $height] = $this->sheet();
        $free = $this->margin - design::BLEED;
        $white = self::box('#ffffff');
        $black = self::box('#000000');
        $elements = [
            ['x' => 0, 'y' => 0, 'width' => $width, 'height' => $free] + $white,
            ['x' => 0, 'y' => $height - $free, 'width' => $width, 'height' => $free] + $white,
            ['x' => 0, 'y' => 0, 'width' => $free, 'height' => $height] + $white,
            ['x' => $width - $free, 'y' => 0, 'width' => $free, 'height' => $height] + $white,
        ];
        foreach ([$this->margin, $width - $this->margin] as $x) {
            $elements[] = ['x' => $x, 'y' => 0, 'width' => 1, 'height' => $free - 5] + $black;
            $elements[] = ['x' => $x, 'y' => $height - $free + 5, 'width' => 1, 'height' => $free - 5] + $black;
        }
        foreach ([$this->margin, $height - $this->margin] as $y) {
            $elements[] = ['x' => 0, 'y' => $y, 'width' => $free - 5, 'height' => 1] + $black;
            $elements[] = ['x' => $width - $free + 5, 'y' => $y, 'width' => $free - 5, 'height' => 1] + $black;
        }
        return $elements;
    }

    /**
     * An area in one colour.
     *
     * @param string $color
     * @return array
     */
    private static function box(string $color): array {
        return ['type' => 'box', 'fill' => $color, 'line' => 0, 'color' => $color];
    }

    /**
     * A date in the time zone of the site.
     *
     * @param int $time
     * @return string
     */
    private static function date(int $time): string {
        return userdate($time, get_string('strftimedate', 'langconfig'), \core_date::get_server_timezone());
    }

    /**
     * A name as plain text.
     *
     * @param string $name
     * @return string
     */
    private static function plain(string $name): string {
        return format_string($name, true, ['context' => \core\context\system::instance(), 'escape' => false]);
    }
}
