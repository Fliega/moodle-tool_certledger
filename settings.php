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
 * Admin pages and settings of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('tools', new admin_category('tool_certledger', new lang_string('pluginname', 'tool_certledger')));

$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_ledger',
    new lang_string('ledger', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/index.php'),
    'tool/certledger:viewledger'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_templates',
    new lang_string('templates', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/templates.php'),
    'tool/certledger:managetemplates'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_issue',
    new lang_string('issuecredential', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/issue.php'),
    'tool/certledger:issue'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_import',
    new lang_string('import', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/import.php'),
    'tool/certledger:issue'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_keys',
    new lang_string('keys', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/keys.php'),
    'tool/certledger:managekeys'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_certledger_settings', new lang_string('settings', 'tool_certledger'));
    $settings->add(new admin_setting_configcheckbox(
        'tool_certledger/publicverify',
        new lang_string('publicverify', 'tool_certledger'),
        new lang_string('publicverify_desc', 'tool_certledger'),
        1
    ));
    $settings->add(new admin_setting_configselect(
        'tool_certledger/showname',
        new lang_string('showname', 'tool_certledger'),
        new lang_string('showname_desc', 'tool_certledger'),
        1,
        [
            0 => new lang_string('never'),
            1 => new lang_string('showname:everyone', 'tool_certledger'),
            \tool_certledger\local\pin::SHOWNAME_WITH_PIN => new lang_string('showname:pin', 'tool_certledger'),
        ]
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_certledger/linkedin',
        new lang_string('linkedin', 'tool_certledger'),
        new lang_string('linkedin_desc', 'tool_certledger'),
        1
    ));
    $settings->add(new admin_setting_configselect(
        'tool_certledger/renderer',
        new lang_string('renderer', 'tool_certledger'),
        new lang_string('renderer_desc', 'tool_certledger'),
        'builtin',
        [
            'builtin' => new lang_string('renderer:builtin', 'tool_certledger'),
            'chromium' => new lang_string('renderer:chromium', 'tool_certledger'),
            'weasyprint' => new lang_string('renderer:weasyprint', 'tool_certledger'),
        ]
    ));
    foreach (['chromium', 'weasyprint'] as $renderer) {
        $settings->add(new admin_setting_configexecutable(
            "tool_certledger/{$renderer}path",
            new lang_string("{$renderer}path", 'tool_certledger'),
            new lang_string("{$renderer}path_desc", 'tool_certledger'),
            ''
        ));
        $settings->hide_if("tool_certledger/{$renderer}path", 'tool_certledger/renderer', 'neq', $renderer);
    }
    $ADMIN->add('tool_certledger', $settings);
    $settings = null;
}
