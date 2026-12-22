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

use tool_certledger\local\chain;

/**
 * A credential was revoked.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credential_revoked extends \core\event\base {
    /**
     * Creates the event for a credential.
     *
     * @param \stdClass $issue
     * @return self
     */
    public static function create_from_issue(\stdClass $issue): self {
        return self::create([
            'context' => \core\context\system::instance(),
            'objectid' => $issue->id,
            'userid' => chain::actor(),
            'relateduserid' => $issue->userid ?: null,
            'other' => ['templateid' => (int) $issue->templateid],
        ]);
    }

    /**
     * Sets the basic properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'tool_certledger_issues';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event:credential_revoked', 'tool_certledger');
    }

    /**
     * What happened, for the logs.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' revoked the credential with id '$this->objectid' "
            . "of the user with id '$this->relateduserid'.";
    }

    /**
     * Page of the event.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/admin/tool/certledger/index.php');
    }
}
