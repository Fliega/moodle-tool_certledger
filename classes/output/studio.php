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

namespace tool_certledger\output;

use core\output\renderer_base;
use tool_certledger\local\design;
use tool_certledger\local\design_store;
use tool_certledger\local\ledger;
use tool_certledger\local\pdf\layout;
use tool_certledger\local\site_language;

/**
 * The editor for a design.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class studio implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $template
     * @param int $designid Stored design whose images can be used
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $template,
        /** @var int */
        private readonly int $designid,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $images = [];
        foreach (design_store::images($this->designid) as $name => $file) {
            $images[$name] = \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                'tool_certledger',
                design_store::FILEAREA,
                $file->get_itemid(),
                '/',
                $name
            )->out(false);
        }
        $formats = array_keys(design::FORMATS);
        $defaults = site_language::run(
            fn(): array => array_map(fn(string $format): array => design::default($format)->data, $formats)
        );
        return [
            'config' => json_encode([
                'formats' => design::FORMATS,
                'defaults' => array_combine($formats, $defaults),
                'images' => (object) $images,
                'values' => $this->sample(),
                'labels' => array_combine(['text', 'image', 'qr', 'box'], array_map(
                    fn(string $type): string => get_string("add{$type}", 'tool_certledger'),
                    ['text', 'image', 'qr', 'box']
                )),
            ], JSON_THROW_ON_ERROR),
            'formats' => self::options('format', $formats),
            'fonts' => self::options('font', design::FONTS),
            'aligns' => self::options('align', design::ALIGN),
            'images' => array_keys($images),
            'fields' => array_map(fn(string $field): string => '{' . $field . '}', design::FIELDS),
        ];
    }

    /**
     * Example values for the fields.
     *
     * @return string[]
     */
    private function sample(): array {
        global $USER;
        $now = \core\di::get(\core\clock::class)->time();
        $issue = (object) ['code' => str_repeat('0', 32), 'timeissued' => $now];
        $issue->timeexpires = ledger::expiry($this->template, $now);
        $payload = json_decode(ledger::payload($issue, $this->template, [], ''));
        return site_language::run(fn(): array => layout::values($payload, fullname($USER, true)));
    }

    /**
     * Options of a menu.
     *
     * @param string $name
     * @param string[] $values
     * @return array[]
     */
    private static function options(string $name, array $values): array {
        return array_map(fn(string $value): array => [
            'value' => $value,
            'label' => get_string("{$name}:{$value}", 'tool_certledger'),
        ], $values);
    }
}
