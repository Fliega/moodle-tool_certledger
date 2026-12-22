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

/**
 * What a document looks like: a page format, a background and elements with fixed positions.
 *
 * Lengths are whole tenths of a millimetre, measured from the top left corner of the finished page. Font sizes are in points.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class design {
    /** @var int[][] Width and height by format */
    public const FORMATS = [
        'a4landscape' => [2970, 2100],
        'a4portrait' => [2100, 2970],
        'letterlandscape' => [2794, 2159],
        'letterportrait' => [2159, 2794],
        'cr80' => [856, 540],
    ];

    /** @var string[] What can stand in a text, in curly brackets */
    public const FIELDS = ['recipient', 'credential', 'description', 'issuer', 'issued', 'expires', 'credits', 'code'];

    /** @var int What is printed beyond the edge and cut off */
    public const BLEED = 30;

    /** @var string[] */
    public const FONTS = ['sans', 'serif', 'mono'];

    /** @var string[] */
    public const ALIGN = ['left', 'center', 'right'];

    /** @var int */
    private const MAX_ELEMENTS = 100;

    /** @var int */
    private const MAX_TEXT = 2000;

    /** @var int */
    private const MAX_LENGTH = 3100;

    /**
     * Constructor.
     *
     * @param array $data Checked data
     */
    private function __construct(
        /** @var array Format, background, elements and images */
        public readonly array $data,
    ) {
    }

    /**
     * Reads a design that comes from the browser. Unknown properties are dropped.
     *
     * @param string $json
     * @param string[] $images SHA-256 of the available images by file name
     * @return self
     * @throws \moodle_exception
     */
    public static function from_json(string $json, array $images = []): self {
        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['elements'] ?? null) || count($data['elements']) > self::MAX_ELEMENTS) {
            throw new \moodle_exception('error:design', 'tool_certledger');
        }
        $image = self::text($data['background'] ?? [], 'image');
        $clean = [
            'format' => self::choice($data, 'format', array_keys(self::FORMATS)),
            'background' => [
                'color' => self::color($data['background'] ?? [], 'color'),
                'image' => $image === '' ? '' : self::image($image, $images),
            ],
            'elements' => array_map(
                fn(mixed $element): array => self::element(is_array($element) ? $element : [], $images),
                array_values($data['elements'])
            ),
            'images' => [],
        ];
        ksort($images, SORT_STRING);
        foreach ($images as $name => $hash) {
            $clean['images'][] = ['name' => (string) $name, 'sha256' => $hash];
        }
        return new self($clean);
    }

    /**
     * Reads a design from the database, where only checked ones are stored.
     *
     * @param string $json
     * @return self
     */
    public static function from_stored(string $json): self {
        return new self(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * The design used until somebody makes another one.
     *
     * @param string $format
     * @return self
     */
    public static function default(string $format = 'a4landscape'): self {
        [$width, $height] = self::FORMATS[$format];
        $elements = $format === 'cr80' ? self::default_card() : self::default_certificate($width, $height);
        return self::from_json(json_encode([
            'format' => $format,
            'background' => ['color' => '#ffffff', 'image' => ''],
            'elements' => $elements,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The one form in which a design is stored and hashed.
     *
     * @return string
     */
    public function to_json(): string {
        return canonical_json::encode($this->data);
    }

    /**
     * Width and height of the finished page.
     *
     * @return int[]
     */
    public function size(): array {
        return self::FORMATS[$this->data['format']];
    }

    /**
     * Checks an element.
     *
     * @param array $element
     * @param string[] $images
     * @return array
     */
    private static function element(array $element, array $images): array {
        $type = self::choice($element, 'type', ['text', 'image', 'qr', 'box']);
        $clean = [
            'type' => $type,
            'x' => self::number($element, 'x', -self::BLEED, self::MAX_LENGTH),
            'y' => self::number($element, 'y', -self::BLEED, self::MAX_LENGTH),
            'width' => self::number($element, 'width', 1, self::MAX_LENGTH),
        ];
        // A code is always square.
        $clean['height'] = $type === 'qr' ? $clean['width'] : self::number($element, 'height', 1, self::MAX_LENGTH);
        return $clean + match ($type) {
            'text' => [
                'text' => self::text($element, 'text'),
                'font' => self::choice($element, 'font', self::FONTS),
                'size' => self::number($element, 'size', 4, 200),
                'bold' => !empty($element['bold']),
                'italic' => !empty($element['italic']),
                'align' => self::choice($element, 'align', self::ALIGN),
                'color' => self::color($element, 'color'),
            ],
            'image' => ['file' => self::image(self::text($element, 'file'), $images)],
            'box' => [
                'fill' => self::text($element, 'fill') === '' ? '' : self::color($element, 'fill'),
                'line' => self::number($element, 'line', 0, 200),
                'color' => self::color($element, 'color'),
            ],
            default => [],
        };
    }

    /**
     * A whole number within limits.
     *
     * @param array $data
     * @param string $key
     * @param int $min
     * @param int $max
     * @return int
     * @throws \moodle_exception
     */
    private static function number(array $data, string $key, int $min, int $max): int {
        $value = $data[$key] ?? null;
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new \moodle_exception('error:design', 'tool_certledger', '', null, $key);
        }
        return $value;
    }

    /**
     * One of several values.
     *
     * @param array $data
     * @param string $key
     * @param string[] $choices
     * @return string
     * @throws \moodle_exception
     */
    private static function choice(array $data, string $key, array $choices): string {
        $value = $data[$key] ?? null;
        if (!in_array($value, $choices, true)) {
            throw new \moodle_exception('error:design', 'tool_certledger', '', null, $key);
        }
        return $value;
    }

    /**
     * A colour such as #1d3c5a.
     *
     * @param array $data
     * @param string $key
     * @return string
     * @throws \moodle_exception
     */
    private static function color(array $data, string $key): string {
        $value = strtolower(self::text($data, $key));
        if (!preg_match('/^#[0-9a-f]{6}$/D', $value)) {
            throw new \moodle_exception('error:design', 'tool_certledger', '', null, $key);
        }
        return $value;
    }

    /**
     * A text without control characters.
     *
     * @param array $data
     * @param string $key
     * @return string
     * @throws \moodle_exception
     */
    private static function text(array $data, string $key): string {
        $value = $data[$key] ?? '';
        if (!is_string($value) || \core_text::strlen($value) > self::MAX_TEXT) {
            throw new \moodle_exception('error:designtext', 'tool_certledger', '', self::MAX_TEXT);
        }
        return preg_replace('/[^\P{Cc}\n]/u', '', str_replace("\r\n", "\n", $value));
    }

    /**
     * The name of an image that exists.
     *
     * @param string $name
     * @param string[] $images
     * @return string
     * @throws \moodle_exception
     */
    private static function image(string $name, array $images): string {
        if (!isset($images[$name])) {
            throw new \moodle_exception('error:designimage', 'tool_certledger', '', $name);
        }
        return $name;
    }

    /**
     * Elements of a certificate.
     *
     * @param int $width
     * @param int $height
     * @return array[]
     */
    private static function default_certificate(int $width, int $height): array {
        $y = fn(int $value): int => intdiv($value * $height, 2100);
        $line = fn(string $text, int $top, int $high, int $size): array => [
            'type' => 'text', 'x' => 250, 'y' => $y($top), 'width' => $width - 500, 'height' => $high, 'text' => $text,
            'font' => 'serif', 'size' => $size, 'bold' => false, 'italic' => false, 'align' => 'center', 'color' => '#1d2733',
        ];
        return [
            [
                'type' => 'box', 'x' => 100, 'y' => 100, 'width' => $width - 200, 'height' => $height - 200,
                'fill' => '', 'line' => 12, 'color' => '#1d3c5a',
            ],
            ['color' => '#1d3c5a', 'bold' => true] + $line(get_string('default:title', 'tool_certledger'), 250, 180, 38),
            $line(get_string('default:awardedto', 'tool_certledger'), 510, 80, 14),
            ['bold' => true] + $line('{recipient}', 620, 170, 34),
            $line(get_string('default:for', 'tool_certledger'), 850, 80, 14),
            ['bold' => true] + $line('{credential}', 950, 130, 24),
            $line('{description}', 1120, 260, 13),
            [
                'text' => implode("\n", [
                    get_string('issuer', 'tool_certledger') . ': {issuer}',
                    get_string('issuedon', 'tool_certledger') . ': {issued}',
                    get_string('expireson', 'tool_certledger') . ': {expires}',
                ]),
                'width' => $width - 1000, 'align' => 'left',
            ] + $line('', 1490, 280, 13),
            ['type' => 'qr', 'x' => $width - 610, 'y' => $y(1430), 'width' => 360],
            ['font' => 'mono', 'align' => 'right'] + $line('{code}', 1850, 50, 9),
        ];
    }

    /**
     * Elements of a card.
     *
     * @return array[]
     */
    private static function default_card(): array {
        $line = fn(string $text, int $top, int $high, int $size): array => [
            'type' => 'text', 'x' => 40, 'y' => $top, 'width' => 510, 'height' => $high, 'text' => $text,
            'font' => 'sans', 'size' => $size, 'bold' => false, 'italic' => false, 'align' => 'left', 'color' => '#1d2733',
        ];
        return [
            [
                'type' => 'box', 'x' => -30, 'y' => -30, 'width' => 916, 'height' => 130,
                'fill' => '#1d3c5a', 'line' => 0, 'color' => '#1d3c5a',
            ],
            ['width' => 776, 'color' => '#ffffff', 'bold' => true] + $line('{issuer}', 30, 50, 9),
            ['bold' => true] + $line('{recipient}', 150, 70, 14),
            $line('{credential}', 235, 110, 10),
            $line(get_string('expireson', 'tool_certledger') . ': {expires}', 385, 40, 7),
            ['font' => 'mono'] + $line('{code}', 460, 30, 6),
            ['type' => 'qr', 'x' => 570, 'y' => 180, 'width' => 246],
        ];
    }
}
