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
 * Serves the images of designs to the studio, the files of external credentials to holders and reviewers, and the logos of tenants.
 *
 * Documents are only available on document.php.
 *
 * @param \stdClass $course
 * @param \stdClass|null $cm
 * @param \context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool False if there is no such file
 */
function tool_certledger_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $DB, $USER;
    if ($context instanceof \core\context\system && $filearea === \tool_certledger\local\tenant\tenants::FILEAREA) {
        return tool_certledger_send_logo($args, $forcedownload, $options);
    }
    $external = $filearea === \tool_certledger\local\vault::FILEAREA;
    if (
        !$context instanceof \core\context\system
        || (!$external && $filearea !== \tool_certledger\local\design_store::FILEAREA)
    ) {
        return false;
    }
    require_login(null, false);
    if (!$external) {
        require_capability('tool/certledger:managetemplates', $context);
    } else if (!$DB->record_exists(\tool_certledger\local\vault::TABLE, ['id' => (int) $args[0], 'userid' => $USER->id])) {
        require_capability('tool/certledger:reviewexternal', $context);
    }
    $file = get_file_storage()->get_file($context->id, 'tool_certledger', $filearea, (int) $args[0], '/', (string) end($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    // Files from learners are never shown inside the site.
    send_stored_file($file, $external ? 0 : DAYSECS, 0, $external || $forcedownload, $options);
}

/**
 * Serves the logo of a tenant. It is as public as the verification page.
 *
 * @param array $args Id of the tenant, hash of the file and its name
 * @param bool $forcedownload
 * @param array $options
 * @return bool False if there is no such file
 */
function tool_certledger_send_logo(array $args, bool $forcedownload, array $options): bool {
    if (!get_config('tool_certledger', 'publicverify')) {
        require_login(null, false);
    }
    $file = \tool_certledger\local\tenant\tenants::public_logo((int) $args[0], (string) ($args[1] ?? ''));
    if (!$file) {
        return false;
    }
    send_stored_file($file, WEEKSECS, 0, $forcedownload, $options);
}

/**
 * Adds links to the own credentials, and to approvals for those who may have to decide, to the profile page.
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
    if (\tool_certledger\local\approval\approvers::is_candidate((int) $user->id)) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'miscellaneous',
            'tool_certledger_approvals',
            get_string('approvals', 'tool_certledger'),
            'tool_certledger',
            new \moodle_url('/admin/tool/certledger/approvals.php')
        ));
    }
}
