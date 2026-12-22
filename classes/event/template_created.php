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
 * A credential template was created.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_created extends \core\event\base {
    /**
     * Creates the event for a template.
     *
     * @param int $id
     * @return self
     */
    public static function create_from_id(int $id): self {
        return self::create(['context' => \core\context\system::instance(), 'objectid' => $id]);
    }

    /**
     * Sets the basic properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'tool_certledger_templates';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event:template_created', 'tool_certledger');
    }

    /**
     * What happened, for the logs.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' created the credential template with id '$this->objectid'.";
    }

    /**
     * Page of the event.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/admin/tool/certledger/templates.php');
    }
}
