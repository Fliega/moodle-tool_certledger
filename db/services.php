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
 * Web services of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'tool_certledger_check_credential' => [
        'classname' => \tool_certledger\external\check_credential::class,
        'description' => 'Whether a credential counts now, for access control',
        'type' => 'read',
        'capabilities' => 'tool/certledger:checkaccess',
    ],
    'tool_certledger_check_person' => [
        'classname' => \tool_certledger\external\check_person::class,
        'description' => 'Whether a person has a credential from a template that counts now, for access control',
        'type' => 'read',
        'capabilities' => 'tool/certledger:checkaccess',
    ],
    'tool_certledger_issue_credential' => [
        'classname' => \tool_certledger\external\issue_credential::class,
        'description' => 'Issues a credential to a user, or asks for approval if the template needs it',
        'type' => 'write',
        'capabilities' => 'tool/certledger:issue',
    ],
    'tool_certledger_update_print_order' => [
        'classname' => \tool_certledger\external\update_print_order::class,
        'description' => 'Takes note of what a print service reports on an order',
        'type' => 'write',
        'capabilities' => 'tool/certledger:updateprints',
    ],
];
