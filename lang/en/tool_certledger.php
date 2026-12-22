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
 * English strings of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['archive'] = 'Archive';
$string['archived'] = 'Archived';
$string['certledger:issue'] = 'Issue credentials';
$string['certledger:managetemplates'] = 'Manage credential templates';
$string['certledger:revoke'] = 'Revoke credentials';
$string['certledger:viewledger'] = 'View issued credentials';
$string['ceucredits'] = 'Credits';
$string['ceucredits_help'] = 'Continuing education credits (CEU, CPD) that this credential is worth.';
$string['check'] = 'Check';
$string['clihelp'] = 'Checks the credential ledger for changes made outside of the plugin.

Prints every problem, the number of entries and the hash of the last entry. Keep that hash outside of Moodle: only with it
can you notice that the end of the ledger was cut off or that the whole ledger was written again.
Ends with status 1 if there are problems.

Options:
-h, --help    Print this help

Example:
$ sudo -u www-data php admin/tool/certledger/cli/verify_ledger.php';
$string['code'] = 'Verification code';
$string['credential'] = 'Credential';
$string['damaged'] = 'The record of this credential does not match the ledger. It may have been changed. Please contact the issuer.';
$string['description'] = 'Description';
$string['description_help'] = 'What the holder has shown or learned. Shown on the verification page.';
$string['edittemplate'] = 'Edit template';
$string['erased'] = 'Erased';
$string['error:alreadyissued'] = 'This user already has a valid credential from this template.';
$string['error:alreadyrevoked'] = 'This credential is already revoked.';
$string['error:archived'] = 'This template is archived.';
$string['error:busy'] = 'The ledger is busy. Please try again.';
$string['error:ceucredits'] = 'Enter a number from 0 to 9999.';
$string['error:user'] = 'Choose an active user.';
$string['error:validitydays'] = 'Enter a number from 0 to 36500.';
$string['event:credential_issued'] = 'Credential issued';
$string['event:credential_revoked'] = 'Credential revoked';
$string['event:template_created'] = 'Credential template created';
$string['event:template_updated'] = 'Credential template updated';
$string['expireson'] = 'Expires on';
$string['issuecredential'] = 'Issue credential';
$string['issued'] = 'The credential was issued.';
$string['issuedon'] = 'Issued on';
$string['issuer'] = 'Issuer';
$string['ledger'] = 'Issued credentials';
$string['newtemplate'] = 'New template';
$string['noissues'] = 'No credentials have been issued yet.';
$string['note'] = 'Internal note';
$string['note_help'] = 'Not shown to the public. It is part of the data the recipient gets with a privacy export.';
$string['notemplates'] = 'There are no templates in use yet.';
$string['notfound'] = 'There is no credential with this code. Check that you entered all 32 characters.';
$string['pluginname'] = 'Credential ledger';
$string['privacy:actions'] = 'Actions in the ledger';
$string['privacy:metadata:tool_certledger_claims'] = 'Personal details of a credential. They are deleted on erasure.';
$string['privacy:metadata:tool_certledger_claims:disclosure'] = 'The detail itself, such as the name of the recipient';
$string['privacy:metadata:tool_certledger_claims:name'] = 'Kind of detail';
$string['privacy:metadata:tool_certledger_issues'] = 'Issued credentials';
$string['privacy:metadata:tool_certledger_issues:code'] = 'Verification code';
$string['privacy:metadata:tool_certledger_issues:payload'] = 'The credential as it was issued, without personal details';
$string['privacy:metadata:tool_certledger_issues:revocationnote'] = 'Internal note on the revocation';
$string['privacy:metadata:tool_certledger_issues:revocationreason'] = 'Why it was revoked';
$string['privacy:metadata:tool_certledger_issues:status'] = 'Whether the credential is revoked';
$string['privacy:metadata:tool_certledger_issues:timeexpires'] = 'When it expires';
$string['privacy:metadata:tool_certledger_issues:timeissued'] = 'When it was issued';
$string['privacy:metadata:tool_certledger_issues:timerevoked'] = 'When it was revoked';
$string['privacy:metadata:tool_certledger_issues:userid'] = 'The recipient';
$string['privacy:metadata:tool_certledger_log'] = 'Log of all actions. It proves that credentials were not changed, so its entries are not deleted.';
$string['privacy:metadata:tool_certledger_log:action'] = 'What was done';
$string['privacy:metadata:tool_certledger_log:actorid'] = 'Who issued, revoked or erased a credential';
$string['privacy:metadata:tool_certledger_log:timecreated'] = 'When it was done';
$string['publicverify'] = 'Public verification';
$string['publicverify_desc'] = 'Anyone who has the code of a credential can check it without logging in. If this is off, only people who can view the ledger can check credentials.';
$string['reason'] = 'Reason';
$string['reason:error'] = 'Issued by mistake';
$string['reason:fraud'] = 'Obtained by deception';
$string['reason:other'] = 'Other';
$string['reason:superseded'] = 'Replaced by a newer credential';
$string['reason:withdrawn'] = 'Qualification withdrawn';
$string['reason_help'] = 'Shown to everyone who checks the credential.';
$string['recipient'] = 'Recipient';
$string['result'] = 'Result';
$string['revoke'] = 'Revoke';
$string['revokecredential'] = 'Revoke credential';
$string['revoked'] = 'The credential was revoked.';
$string['revokedon'] = 'Revoked on';
$string['revokeintro'] = 'You are about to revoke "{$a->credential}" of {$a->recipient}. This cannot be undone.';
$string['settings'] = 'Settings';
$string['showname'] = 'Show the name';
$string['showname_desc'] = 'The verification page shows the name of the recipient. Without the name, nobody can tell whom a credential belongs to.';
$string['status:active'] = 'Valid';
$string['status:damaged'] = 'Record changed';
$string['status:expired'] = 'Expired';
$string['status:revoked'] = 'Revoked';
$string['template'] = 'Template';
$string['templates'] = 'Credential templates';
$string['unarchive'] = 'Take back into use';
$string['validity'] = 'Valid for';
$string['validitydays'] = 'Valid for (days)';
$string['validitydays_help'] = 'Number of days after which a credential expires. 0 means that it never expires. Changes apply to new credentials only.';
$string['verify'] = 'Verify a credential';
$string['version'] = 'Version';
