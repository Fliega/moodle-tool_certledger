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

/**
 * Upgrade steps of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Brings the database up to date.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_tool_certledger_upgrade($oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026122201) {
        $table = new xmldb_table('tool_certledger_courses');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'tool_certledger_templates', ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_index('templatecourse', XMLDB_INDEX_UNIQUE, ['templateid', 'courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122201, 'tool', 'certledger');
    }

    if ($oldversion < 2026122202) {
        $table = new xmldb_table('tool_certledger_designs');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('hash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('content', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('hash', XMLDB_KEY_UNIQUE, ['hash']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_templates');
        $field = new xmldb_field('designid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'version');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $key = new xmldb_key('designid', XMLDB_KEY_FOREIGN, ['designid'], 'tool_certledger_designs', ['id']);
            $dbman->add_key($table, $key);
        }

        $table = new xmldb_table('tool_certledger_issues');
        $field = new xmldb_field('filehash', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'revocationnote');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('filehash', XMLDB_INDEX_NOTUNIQUE, ['filehash']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026122202, 'tool', 'certledger');
    }

    if ($oldversion < 2026122203) {
        $table = new xmldb_table('tool_certledger_keys');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('kid', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('algorithm', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('publickey', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('secret', XMLDB_TYPE_TEXT);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timeended', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('kid', XMLDB_KEY_UNIQUE, ['kid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_issues');
        $fields = [
            new xmldb_field('statusindex', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'filehash'),
            new xmldb_field('pin', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'statusindex'),
            new xmldb_field('pinfailures', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0', 'pin'),
            new xmldb_field('pinpauseduntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'pinfailures'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $index = new xmldb_index('statusindex', XMLDB_INDEX_NOTUNIQUE, ['statusindex']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026122203, 'tool', 'certledger');
    }

    return true;
}
