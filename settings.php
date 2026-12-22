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

// In Moodle 4.5, this category exists for administrators only, but managers need some of the pages below.
if (!$ADMIN->locate('tools')) {
    $ADMIN->add('modules', new admin_category('tools', new lang_string('tools', 'admin')));
}
$ADMIN->add('tools', new admin_category('tool_certledger', new lang_string('pluginname', 'tool_certledger')));

$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_ledger',
    new lang_string('ledger', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/index.php'),
    'tool/certledger:viewledger'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_alerts',
    new lang_string('alerts', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/alerts.php'),
    'tool/certledger:viewalerts'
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
    'tool_certledger_approvals',
    new lang_string('approvals', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/approvals.php'),
    ['tool/certledger:viewledger', 'tool/certledger:approve']
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_vault',
    new lang_string('vault', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/vault.php'),
    'tool/certledger:reviewexternal'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_credits',
    new lang_string('credits', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/credits.php'),
    'tool/certledger:viewledger'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_binder',
    new lang_string('binder', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/binder.php'),
    'tool/certledger:exportbinder'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_cards',
    new lang_string('cards', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/cards.php'),
    'tool/certledger:viewledger'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_payments',
    new lang_string('payments', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/payments.php'),
    'tool/certledger:managepayments'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_prints',
    new lang_string('prints', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/prints.php'),
    'tool/certledger:orderprints'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_tenants',
    new lang_string('tenants', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/tenants.php'),
    'tool/certledger:managetenants'
));
$ADMIN->add('tool_certledger', new admin_externalpage(
    'tool_certledger_connections',
    new lang_string('connections', 'tool_certledger'),
    new moodle_url('/admin/tool/certledger/connections.php'),
    'tool/certledger:manageconnections'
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
    $settings->add(new admin_setting_configtext(
        'tool_certledger/expirynotices',
        new lang_string('expirynotices', 'tool_certledger'),
        new lang_string('expirynotices_desc', 'tool_certledger'),
        '60, 30, 7',
        '/^\s*(\d{1,4}(\s*,\s*\d{1,4})*)?\s*$/'
    ));
    $months = [];
    foreach (range(1, 12) as $month) {
        $months[$month] = userdate(gmmktime(12, 0, 0, $month, 15, 2026), '%B', 0);
    }
    $settings->add(new admin_setting_configselect(
        'tool_certledger/yearstart',
        new lang_string('yearstart', 'tool_certledger'),
        new lang_string('yearstart_desc', 'tool_certledger'),
        1,
        $months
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

    $settings->add(new admin_setting_configexecutable(
        'tool_certledger/exportcommand',
        new lang_string('exportcommand', 'tool_certledger'),
        new lang_string('exportcommand_desc', 'tool_certledger'),
        ''
    ));

    $settings->add(new admin_setting_heading(
        'tool_certledger/pdfsignature',
        new lang_string('pdfsignature', 'tool_certledger'),
        new lang_string('pdfsignature_desc', 'tool_certledger')
    ));
    $settings->add(new admin_setting_configselect(
        'tool_certledger/pdfsigner',
        new lang_string('pdfsigner', 'tool_certledger'),
        new lang_string('pdfsigner_desc', 'tool_certledger'),
        '',
        [
            '' => new lang_string('pdfsigner:none', 'tool_certledger'),
            'p12' => new lang_string('pdfsigner:p12', 'tool_certledger'),
            'command' => new lang_string('pdfsigner:command', 'tool_certledger'),
        ]
    ));
    $settings->add(new admin_setting_configfile(
        'tool_certledger/p12file',
        new lang_string('p12file', 'tool_certledger'),
        new lang_string('p12file_desc', 'tool_certledger'),
        ''
    ));
    $settings->hide_if('tool_certledger/p12file', 'tool_certledger/pdfsigner', 'neq', 'p12');
    $settings->add(new admin_setting_encryptedpassword(
        'tool_certledger/p12password',
        get_string('p12password', 'tool_certledger'),
        get_string('p12password_desc', 'tool_certledger')
    ));
    $settings->hide_if('tool_certledger/p12password', 'tool_certledger/pdfsigner', 'neq', 'p12');
    $settings->add(new admin_setting_configexecutable(
        'tool_certledger/signcommand',
        new lang_string('signcommand', 'tool_certledger'),
        new lang_string('signcommand_desc', 'tool_certledger'),
        ''
    ));
    $settings->hide_if('tool_certledger/signcommand', 'tool_certledger/pdfsigner', 'neq', 'command');
    $settings->add(new admin_setting_configfile(
        'tool_certledger/signcertificates',
        new lang_string('signcertificates', 'tool_certledger'),
        new lang_string('signcertificates_desc', 'tool_certledger'),
        ''
    ));
    $settings->hide_if('tool_certledger/signcertificates', 'tool_certledger/pdfsigner', 'neq', 'command');

    $settings->add(new admin_setting_heading(
        'tool_certledger/timestamps',
        new lang_string('timestamps', 'tool_certledger'),
        new lang_string('timestamps_desc', 'tool_certledger')
    ));
    $settings->add(new admin_setting_configtext(
        'tool_certledger/tsaurl',
        new lang_string('tsaurl', 'tool_certledger'),
        new lang_string('tsaurl_desc', 'tool_certledger'),
        '',
        PARAM_URL,
        50
    ));
    $settings->add(new admin_setting_configtext(
        'tool_certledger/tsauser',
        new lang_string('tsauser', 'tool_certledger'),
        new lang_string('tsauser_desc', 'tool_certledger'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_encryptedpassword(
        'tool_certledger/tsapassword',
        get_string('tsapassword', 'tool_certledger'),
        ''
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_certledger/anchorledger',
        new lang_string('anchorledger', 'tool_certledger'),
        new lang_string('anchorledger_desc', 'tool_certledger'),
        1
    ));

    $settings->add(new admin_setting_heading(
        'tool_certledger/alertsettings',
        new lang_string('alerts', 'tool_certledger'),
        new lang_string('alerts_desc', 'tool_certledger')
    ));
    $settings->add(new admin_setting_configtext(
        'tool_certledger/alertvolume',
        new lang_string('alertvolume', 'tool_certledger'),
        new lang_string('alertvolume_desc', 'tool_certledger'),
        100,
        '/^\d{1,6}$/'
    ));
    $settings->add(new admin_setting_configtext(
        'tool_certledger/alertquota',
        new lang_string('alertquota', 'tool_certledger'),
        new lang_string('alertquota_desc', 'tool_certledger'),
        10,
        '/^\d{1,6}$/'
    ));

    $settings->add(new admin_setting_heading(
        'tool_certledger/wallets',
        new lang_string('wallets', 'tool_certledger'),
        new lang_string('wallets_desc', 'tool_certledger')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_certledger/oid4vci',
        new lang_string('oid4vci', 'tool_certledger'),
        new lang_string('oid4vci_desc', 'tool_certledger'),
        0
    ));
    $settings->add(new admin_setting_configfile(
        'tool_certledger/applep12file',
        new lang_string('applep12file', 'tool_certledger'),
        new lang_string('applep12file_desc', 'tool_certledger'),
        ''
    ));
    $settings->add(new admin_setting_encryptedpassword(
        'tool_certledger/applep12password',
        get_string('applep12password', 'tool_certledger'),
        get_string('p12password_desc', 'tool_certledger')
    ));
    $settings->add(new admin_setting_configfile(
        'tool_certledger/applewwdrfile',
        new lang_string('applewwdrfile', 'tool_certledger'),
        new lang_string('applewwdrfile_desc', 'tool_certledger'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'tool_certledger/googleissuerid',
        new lang_string('googleissuerid', 'tool_certledger'),
        new lang_string('googleissuerid_desc', 'tool_certledger'),
        '',
        '/^\d*$/'
    ));
    $settings->add(new admin_setting_configfile(
        'tool_certledger/googlekeyfile',
        new lang_string('googlekeyfile', 'tool_certledger'),
        new lang_string('googlekeyfile_desc', 'tool_certledger'),
        ''
    ));
    $ADMIN->add('tool_certledger', $settings);
    $settings = null;
}
