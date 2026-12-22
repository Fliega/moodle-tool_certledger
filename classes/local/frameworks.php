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
 * Terms of European frameworks in a template: skills and occupations from ESCO, and the level in the EQF.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class frameworks {
    /** @var int Highest level of the European Qualifications Framework */
    public const EQF_LEVELS = 8;

    /** @var int Terms in a template */
    public const MAX_TERMS = 20;

    /** @var string A line of the form: address of the term, then its name */
    private const LINE = '~^https?://(data\.europa\.eu/esco/[a-z][a-z0-9-]*/[a-z0-9][a-z0-9._-]*)\s+(\S.*)$~iuD';

    /**
     * Reads the terms of a template.
     *
     * @param string|null $text One term in each line
     * @return array[] Lists of uri and name
     * @throws \UnexpectedValueException With the line that cannot be read
     */
    public static function parse(?string $text): array {
        $terms = [];
        foreach (preg_split('/\R/', (string) $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!preg_match(self::LINE, $line, $match) || \core_text::strlen($match[2]) > 255) {
                throw new \UnexpectedValueException($line);
            }
            // ESCO identifies its terms by http addresses, although they can be opened with https as well.
            $uri = 'http://' . $match[1];
            $terms[$uri] = ['uri' => $uri, 'name' => $match[2]];
        }
        return array_values($terms);
    }

    /**
     * Brings the terms into the form in which they are stored.
     *
     * @param string|null $text
     * @return string|null
     */
    public static function clean(?string $text): ?string {
        $lines = array_map(fn(array $term): string => "{$term['uri']} {$term['name']}", self::parse($text));
        return $lines ? implode("\n", $lines) : null;
    }

    /**
     * What a credential refers to, in the words of Open Badges.
     *
     * @param \stdClass $template Part of the payload; older ones have no terms
     * @return array[]
     */
    public static function alignments(\stdClass $template): array {
        $alignments = array_map(fn(\stdClass $term): array => [
            'type' => ['Alignment'],
            'targetName' => $term->name,
            'targetUrl' => $term->uri,
            'targetFramework' => 'ESCO',
        ], $template->skills ?? []);
        if (!empty($template->eqf)) {
            $alignments[] = [
                'type' => ['Alignment'],
                'targetName' => "EQF level {$template->eqf}",
                'targetUrl' => "http://data.europa.eu/snb/eqf/{$template->eqf}",
                'targetFramework' => 'European Qualifications Framework',
            ];
        }
        return $alignments;
    }
}
