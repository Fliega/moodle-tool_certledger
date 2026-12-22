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

namespace tool_certledger\local\approval;

/**
 * The stages of approval of a template. Each one names a role.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stages {
    /** @var string */
    public const TABLE = 'tool_certledger_stages';

    /** @var string What a role needs to be named in a stage */
    public const CAPABILITY = 'tool/certledger:approve';

    /**
     * Roles that have to approve, in this order.
     *
     * @param int $templateid
     * @return int[] Role ids by stage, from 1
     */
    public static function roles(int $templateid): array {
        global $DB;
        return array_map('intval', $DB->get_records_menu(self::TABLE, ['templateid' => $templateid], 'stage', 'stage, roleid'));
    }

    /**
     * Replaces the stages of a template. The version of the template has to go up, so that approval starts again.
     *
     * @param int $templateid
     * @param int[] $roleids Empty values are left out
     * @throws \moodle_exception If credentials are waiting and nobody would have to approve them any more
     */
    public static function set(int $templateid, array $roleids): void {
        global $DB;
        $roleids = array_values(array_filter(array_map('intval', $roleids)));
        if (!$roleids && requests::count_waiting($templateid)) {
            throw new \moodle_exception('error:stagesneeded', 'tool_certledger');
        }
        $DB->delete_records(self::TABLE, ['templateid' => $templateid]);
        foreach ($roleids as $index => $roleid) {
            $DB->insert_record(self::TABLE, (object) [
                'templateid' => $templateid,
                'stage' => $index + 1,
                'roleid' => $roleid,
            ]);
        }
    }

    /**
     * Roles that can be named in a stage.
     *
     * @param int[] $keep Ids of roles that are offered in any case
     * @return string[] Names by id
     */
    public static function menu(array $keep = []): array {
        $able = get_roles_with_capability(self::CAPABILITY, CAP_ALLOW, \core\context\system::instance());
        return array_intersect_key(self::names(), $able + array_flip($keep));
    }

    /**
     * Names of all roles.
     *
     * @return string[] By id
     */
    public static function names(): array {
        return role_get_names(\core\context\system::instance(), ROLENAME_ALIAS, true);
    }

    /**
     * Name of a role.
     *
     * @param int $roleid
     * @return string
     */
    public static function name(int $roleid): string {
        return self::names()[$roleid] ?? get_string('rolemissing', 'tool_certledger');
    }
}
