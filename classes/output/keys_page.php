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
use tool_certledger\local\signing\issuer;
use tool_certledger\local\signing\key_store;

/**
 * The signing keys of the site.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class keys_page implements \core\output\renderable, \core\output\templatable {
    /** @var string[] Classes that work in Bootstrap 4 (Moodle 4.5) and 5 */
    private const CLASSES = [
        'active' => 'bg-success text-white',
        'retired' => 'bg-secondary text-dark',
        'withdrawn' => 'bg-danger text-white',
    ];

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $CFG;
        $keys = array_values(array_map(self::row(...), key_store::all()));
        return [
            'actionurl' => (new \moodle_url('/admin/tool/certledger/keys.php'))->out(false),
            'sesskey' => sesskey(),
            'keys' => $keys,
            'haskeys' => (bool) $keys,
            'ready' => key_store::is_ready(),
            'issuerurl' => issuer::id(),
            'insecure' => !str_starts_with($CFG->wwwroot, 'https://'),
        ];
    }

    /**
     * One key.
     *
     * @param \stdClass $key
     * @return array
     */
    private static function row(\stdClass $key): array {
        $date = get_string('strftimedatetime', 'langconfig');
        return [
            'id' => (int) $key->id,
            'kid' => $key->kid,
            'algorithm' => $key->algorithm,
            'created' => userdate($key->timecreated, $date),
            'ended' => $key->timeended ? userdate($key->timeended, $date) : null,
            'status' => [
                'label' => get_string("keystatus:{$key->status}", 'tool_certledger'),
                'class' => self::CLASSES[$key->status],
            ],
            'canwithdraw' => $key->status !== 'withdrawn',
        ];
    }
}
