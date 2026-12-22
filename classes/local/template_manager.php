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

use tool_certledger\event\template_created;
use tool_certledger\event\template_updated;
use tool_certledger\local\approval\stages;

/**
 * Creates and changes credential templates.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_manager {
    /** @var string */
    public const TABLE = 'tool_certledger_templates';

    /** @var string[] What a user can edit */
    private const FIELDS = [
        'name', 'description', 'ceucredits', 'validitydays', 'gracedays', 'renewaldays', 'resetcourses', 'tenantid',
        'skills', 'eqflevel', 'renewalfee', 'feecurrency', 'feeaccountid',
    ];

    /**
     * Saves a template. Credentials already issued keep the version they were issued with.
     *
     * @param \stdClass $data Fields of the form; with an id an existing template is changed. Without courses or
     *      stages (role ids) these stay as they are
     * @return int Id of the template
     */
    public static function save(\stdClass $data): int {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $record = (object) array_intersect_key((array) $data, array_flip(self::FIELDS));
        $record->timemodified = $now;
        if (isset($record->skills)) {
            $record->skills = frameworks::clean($record->skills);
        }
        if (empty($data->id)) {
            $record->version = 1;
            $record->archived = 0;
            $record->timecreated = $now;
            $transaction = $DB->start_delegated_transaction();
            $record->id = $DB->insert_record(self::TABLE, $record);
            self::save_rules($record->id, $data);
            $transaction->allow_commit();
            template_created::create_from_id($record->id)->trigger();
            return $record->id;
        }
        $record->id = (int) $data->id;
        $record->version = 1 + (int) $DB->get_field(self::TABLE, 'version', ['id' => $record->id], MUST_EXIST);
        // Nobody must be able to approve the new version at the stages of the old one.
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record(self::TABLE, $record);
        self::save_rules($record->id, $data);
        $transaction->allow_commit();
        template_updated::create_from_id($record->id)->trigger();
        return $record->id;
    }

    /**
     * Saves courses and stages, if they are in the data.
     *
     * @param int $id
     * @param \stdClass $data
     */
    private static function save_rules(int $id, \stdClass $data): void {
        if (isset($data->courses)) {
            completion_rule::set_courses($id, (array) $data->courses);
        }
        if (isset($data->stages)) {
            stages::set($id, (array) $data->stages);
        }
    }

    /**
     * Gives a template another design. Credentials already issued keep theirs.
     *
     * @param int $id
     * @param design $design
     * @param \stored_file[] $images
     */
    public static function set_design(int $id, design $design, array $images): void {
        global $DB;
        $template = $DB->get_record(self::TABLE, ['id' => $id], 'id, version, designid', MUST_EXIST);
        $designid = (int) design_store::store($design, $images)->id;
        if ($designid === (int) $template->designid) {
            return;
        }
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'designid' => $designid,
            'version' => $template->version + 1,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
        template_updated::create_from_id($id)->trigger();
    }

    /**
     * Archives a template or takes it back into use. Nothing can be issued from an archived template.
     *
     * @param int $id
     * @param bool $archived
     */
    public static function set_archived(int $id, bool $archived): void {
        global $DB;
        $DB->get_record(self::TABLE, ['id' => $id], 'id', MUST_EXIST);
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'archived' => (int) $archived,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
        template_updated::create_from_id($id)->trigger();
    }

    /**
     * Names of the templates in use, for a menu.
     *
     * @param bool $archived With archived ones
     * @return string[] By id
     */
    public static function menu(bool $archived = false): array {
        global $DB;
        $options = ['context' => \core\context\system::instance()];
        return array_map(
            fn(string $name): string => format_string($name, true, $options),
            $DB->get_records_menu(self::TABLE, $archived ? null : ['archived' => 0], 'name, id', 'id, name')
        );
    }
}
