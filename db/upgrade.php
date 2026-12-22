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

    if ($oldversion < 2026122205) {
        $table = new xmldb_table('tool_certledger_stages');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('stage', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
        $table->add_field('roleid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'tool_certledger_templates', ['id']);
        $table->add_key('roleid', XMLDB_KEY_FOREIGN, ['roleid'], 'role', ['id']);
        $table->add_index('templatestage', XMLDB_INDEX_UNIQUE, ['templateid', 'stage']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_requests');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('requesterid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('origin', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('claims', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timeclosed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'tool_certledger_templates', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'tool_certledger_issues', ['id']);
        $table->add_key('requesterid', XMLDB_KEY_FOREIGN, ['requesterid'], 'user', ['id']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status', 'templateid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_signoffs');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('requestid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('version', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('stage', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
        $table->add_field('roleid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('decision', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('note', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('requestid', XMLDB_KEY_FOREIGN, ['requestid'], 'tool_certledger_requests', ['id']);
        $table->add_key('roleid', XMLDB_KEY_FOREIGN, ['roleid'], 'role', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('requeststage', XMLDB_INDEX_UNIQUE, ['requestid', 'version', 'stage']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_external');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('issuer', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('reference', XMLDB_TYPE_CHAR, '100');
        $table->add_field('timeissued', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timeexpires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('reviewerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('message', XMLDB_TYPE_TEXT);
        $table->add_field('disclosure', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timereviewed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('reviewerid', XMLDB_KEY_FOREIGN, ['reviewerid'], 'user', ['id']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122205, 'tool', 'certledger');
    }

    if ($oldversion < 2026122206) {
        $table = new xmldb_table('tool_certledger_notices');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'tool_certledger_issues', ['id']);
        $table->add_index('issuekind', XMLDB_INDEX_UNIQUE, ['issueid', 'kind']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $fields = [
            'tool_certledger_templates' => [
                new xmldb_field('gracedays', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'validitydays'),
                new xmldb_field('renewaldays', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'gracedays'),
                new xmldb_field('resetcourses', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'renewaldays'),
            ],
            'tool_certledger_issues' => [
                new xmldb_field('graceuntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'pinpauseduntil'),
                new xmldb_field('credits', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0', 'graceuntil'),
                new xmldb_field('legalhold', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'credits'),
                new xmldb_field('holdnote', XMLDB_TYPE_TEXT, null, null, null, null, null, 'legalhold'),
                new xmldb_field('eraseonrelease', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'holdnote'),
            ],
        ];
        foreach ($fields as $name => $list) {
            $table = new xmldb_table($name);
            foreach ($list as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        $index = new xmldb_index('timeexpires', XMLDB_INDEX_NOTUNIQUE, ['timeexpires']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // The credits of older credentials are only in their payload.
        $issues = $DB->get_recordset('tool_certledger_issues', null, 'id', 'id, payload');
        foreach ($issues as $issue) {
            $credits = json_decode($issue->payload)->template->credits ?? 0;
            if ((float) $credits > 0) {
                $DB->set_field('tool_certledger_issues', 'credits', $credits, ['id' => $issue->id]);
            }
        }
        $issues->close();
        upgrade_plugin_savepoint(true, 2026122206, 'tool', 'certledger');
    }

    if ($oldversion < 2026122207) {
        $table = new xmldb_table('tool_certledger_tenants');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('url', XMLDB_TYPE_CHAR, '255');
        $table->add_field('domain', XMLDB_TYPE_CHAR, '253');
        $table->add_field('color', XMLDB_TYPE_CHAR, '7');
        $table->add_field('limited', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('balance', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Everything so far was issued by the site itself.
        foreach (['tool_certledger_templates' => 'designid', 'tool_certledger_issues' => 'eraseonrelease'] as $name => $previous) {
            $table = new xmldb_table($name);
            $field = new xmldb_field('tenantid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
                $dbman->add_key($table, new xmldb_key(
                    'tenantid',
                    XMLDB_KEY_FOREIGN,
                    ['tenantid'],
                    'tool_certledger_tenants',
                    ['id']
                ));
            }
        }
        upgrade_plugin_savepoint(true, 2026122207, 'tool', 'certledger');
    }

    if ($oldversion < 2026122208) {
        $table = new xmldb_table('tool_certledger_connections');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('way', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('url', XMLDB_TYPE_CHAR, '1000');
        $table->add_field('secret', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('token', XMLDB_TYPE_TEXT);
        $table->add_field('tenantid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('personal', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('lastentry', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timesent', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lasterror', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('tenantid', XMLDB_KEY_FOREIGN, ['tenantid'], 'tool_certledger_tenants', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_deliveries');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('connectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('action', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('attempts', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('nextattempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('lasterror', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timeclosed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('connectionid', XMLDB_KEY_FOREIGN, ['connectionid'], 'tool_certledger_connections', ['id']);
        $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'tool_certledger_issues', ['id']);
        $table->add_index('statusnext', XMLDB_INDEX_NOTUNIQUE, ['status', 'nextattempt']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_templates');
        $fields = [
            new xmldb_field('skills', XMLDB_TYPE_TEXT, null, null, null, null, null, 'tenantid'),
            new xmldb_field('eqflevel', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'skills'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $table = new xmldb_table('tool_certledger_issues');
        $index = new xmldb_index('graceuntil', XMLDB_INDEX_NOTUNIQUE, ['graceuntil']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026122208, 'tool', 'certledger');
    }

    if ($oldversion < 2026122209) {
        $table = new xmldb_table('tool_certledger_offers');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('codehash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('pinhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('failures', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tokenhash', XMLDB_TYPE_CHAR, '64');
        $table->add_field('timeexpires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'tool_certledger_issues', ['id']);
        $table->add_index('codehash', XMLDB_INDEX_UNIQUE, ['codehash']);
        $table->add_index('tokenhash', XMLDB_INDEX_NOTUNIQUE, ['tokenhash']);
        $table->add_index('timeexpires', XMLDB_INDEX_NOTUNIQUE, ['timeexpires']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122209, 'tool', 'certledger');
    }

    if ($oldversion < 2026122210) {
        $table = new xmldb_table('tool_certledger_templates');
        $fields = [
            new xmldb_field('renewalfee', XMLDB_TYPE_NUMBER, '12, 3', null, XMLDB_NOTNULL, null, '0', 'eqflevel'),
            new xmldb_field('feecurrency', XMLDB_TYPE_CHAR, '3', null, null, null, null, 'renewalfee'),
            new xmldb_field('feeaccountid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'feecurrency'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $table = new xmldb_table('tool_certledger_payments');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('paymentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('problem', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'tool_certledger_issues', ['id']);
        $table->add_key('paymentid', XMLDB_KEY_FOREIGN_UNIQUE, ['paymentid'], 'payments', ['id']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_prints');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('issueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('connectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('reference', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('copies', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
        $table->add_field('recipient', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('address', XMLDB_TYPE_TEXT);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('tracking', XMLDB_TYPE_CHAR, '255');
        $table->add_field('problem', XMLDB_TYPE_TEXT);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timeclosed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('issueid', XMLDB_KEY_FOREIGN, ['issueid'], 'tool_certledger_issues', ['id']);
        $table->add_key('connectionid', XMLDB_KEY_FOREIGN, ['connectionid'], 'tool_certledger_connections', ['id']);
        $table->add_key('reference', XMLDB_KEY_UNIQUE, ['reference']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122210, 'tool', 'certledger');
    }

    if ($oldversion < 2026122220) {
        $table = new xmldb_table('tool_certledger_alerts');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('subject', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('details', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timeclosed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('closedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('closedby', XMLDB_KEY_FOREIGN, ['closedby'], 'user', ['id']);
        $table->add_index('kindtimeclosed', XMLDB_INDEX_NOTUNIQUE, ['kind', 'timeclosed']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('tool_certledger_anchors');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('seq', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('entryhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('token', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('authority', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $table->add_field('timestamped', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('seq', XMLDB_KEY_UNIQUE, ['seq']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122220, 'tool', 'certledger');
    }

    return true;
}
