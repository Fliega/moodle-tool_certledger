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

namespace tool_certledger\event;

/**
 * Someone downloaded the list of the credentials of a year.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_exported extends \core\event\base {
    /**
     * Creates the event.
     *
     * @param int $year
     * @param int $templateid 0 for all
     * @param string $format
     * @param int|null $tenantid 0 for the site itself, null for all
     * @return self
     */
    public static function create_from_filter(int $year, int $templateid, string $format, ?int $tenantid = null): self {
        return self::create([
            'context' => \core\context\system::instance(),
            'other' => ['year' => $year, 'templateid' => $templateid, 'format' => $format, 'tenantid' => $tenantid],
        ]);
    }

    /**
     * Sets the basic properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event:report_exported', 'tool_certledger');
    }

    /**
     * What happened, for the logs.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' downloaded the credentials of the year '{$this->other['year']}' "
            . "(template '{$this->other['templateid']}', 0 for all).";
    }

    /**
     * Page of the event.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/admin/tool/certledger/credits.php', ['year' => $this->other['year']]);
    }
}
