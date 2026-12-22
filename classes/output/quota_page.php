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
use tool_certledger\local\tenant\quota;

/**
 * The balance of a tenant and what has changed it, apart from issued credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quota_page implements \core\output\renderable, \core\output\templatable {
    /** @var int Changes that are listed */
    private const LIMIT = 50;

    /**
     * Constructor.
     *
     * @param \stdClass $tenant
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $tenant,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $changes = array_map(self::change(...), quota::history((int) $this->tenant->id, self::LIMIT));
        return [
            'limited' => (bool) $this->tenant->limited,
            'balance' => (int) $this->tenant->balance,
            'changes' => $changes,
            'haschanges' => (bool) $changes,
        ];
    }

    /**
     * One change.
     *
     * @param \stdClass $entry
     * @return array
     */
    private static function change(\stdClass $entry): array {
        $actor = $entry->actorid ? \core_user::get_user((int) $entry->actorid) : null;
        return [
            'time' => userdate($entry->timecreated, get_string('strftimedatetime', 'langconfig')),
            'change' => sprintf('%+d', $entry->details->change),
            'limited' => (bool) $entry->details->limited,
            'reference' => $entry->details->reference,
            'actor' => $actor ? fullname($actor, true) : '',
        ];
    }
}
