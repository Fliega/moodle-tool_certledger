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
 * Callbacks of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds a link to the own credentials to the profile page.
 *
 * @param \core_user\output\myprofile\tree $tree
 * @param \stdClass $user
 * @param bool $iscurrentuser
 */
function tool_certledger_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser): void {
    if (!$iscurrentuser || isguestuser($user)) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'miscellaneous',
        'tool_certledger',
        get_string('mycredentials', 'tool_certledger'),
        null,
        new \moodle_url('/admin/tool/certledger/my.php')
    ));
}
