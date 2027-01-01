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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accept'] = 'Accept';
$string['addbox'] = 'Box or frame';
$string['addelement'] = 'Add';
$string['addexternal'] = 'Add external credential';
$string['addimage'] = 'Image';
$string['addqr'] = 'QR code';
$string['addstage'] = 'Add a stage';
$string['addtext'] = 'Text';
$string['addtowallet'] = 'Add to a wallet';
$string['alert'] = 'Alert';
$string['alert:anchor'] = 'The ledger did not get its time stamp: {$a->problem}';
$string['alert:certificate'] = 'The certificate "{$a->name}" expires on {$a->until}. Until it is replaced, nothing can be signed with it after that day.';
$string['alert:certificatebroken'] = 'A certificate cannot be used: {$a->problem}';
$string['alert:connection'] = 'The connection "{$a->name}" does not work. The page "Connections" shows the reason.';
$string['alert:issued'] = '{$a->person} issued {$a->count} credentials within an hour.';
$string['alert:ledger'] = 'The check of the ledger found problems. Number: {$a->count}. The first one: {$a->first}';
$string['alert:quota'] = 'The issuer "{$a->tenant}" has few prepaid credentials left: {$a->left}.';
$string['alert:refund'] = 'Payments that have to be returned: {$a->count}. They are on the page "Payments".';
$string['alert:revoked'] = '{$a->person} revoked {$a->count} credentials within an hour.';
$string['alertclosed'] = 'The alert is closed.';
$string['alertdone'] = 'Closed';
$string['alertopen'] = 'Open';
$string['alertquota'] = 'Prepaid credentials left';
$string['alertquota_desc'] = 'Tell staff when a tenant with a quota has fewer credentials left than this. 0 turns this off.';
$string['alerts'] = 'Alerts';
$string['alerts_desc'] = 'Unusual actions and problems appear on the page "Alerts". People with the permission "See and close alerts" and administrators also get a message.';
$string['alertsintro'] = 'Alerts on certificates, connections, quotas, payments and the ledger close when the problem is solved. All others stay open until someone closes them. You cannot close an alert about yourself.';
$string['alertvolume'] = 'Credentials within an hour';
$string['alertvolume_desc'] = 'Tell staff when someone issues or revokes more credentials than this within an hour. Credentials that the site issues by itself do not count. 0 turns this off.';
$string['algorithm'] = 'Algorithm';
$string['align'] = 'Alignment';
$string['align:center'] = 'Centre';
$string['align:left'] = 'Left';
$string['align:right'] = 'Right';
$string['allconnections'] = 'All connections';
$string['allissuers'] = 'All issuers';
$string['alltemplates'] = 'All templates';
$string['amount'] = 'Amount';
$string['anchorledger'] = 'Time stamps for the ledger';
$string['anchorledger_desc'] = 'Once a day, the last entry of the ledger gets a time stamp. It proves that the entries up to then were not changed later, not even by someone with access to the database.';
$string['applecertificateexpiring'] = 'The certificate for Apple Wallet has expired or expires within 30 days. Without a valid certificate, no new passes are made.';
$string['applep12file'] = 'Apple Wallet: path to the .p12 file';
$string['applep12file_desc'] = 'Full path on the server of the file with the certificate for a Pass Type ID and its key, from the Apple Developer Program. Keep it outside of the web folder. If this is empty, there are no passes for Apple Wallet.';
$string['applep12password'] = 'Apple Wallet: password of the .p12 file';
$string['applewwdrfile'] = 'Apple Wallet: path to the certificate of Apple';
$string['applewwdrfile_desc'] = 'Full path on the server of the intermediate certificate "Worldwide Developer Relations" (.cer or .pem) that has issued your certificate. Apple offers it for download. Not needed if it is part of the .p12 file.';
$string['approval'] = 'Approval';
$string['approvalintro'] = 'Your decision is recorded in the ledger with your user ID. It cannot be changed.';
$string['approvalnote'] = 'Internal note';
$string['approvalnote_help'] = 'Not shown to the recipient on the site. It is part of the data the recipient gets with a privacy export. If you reject, say why.';
$string['approvalproblems'] = 'Requests that could not be approved: {$a}.';
$string['approvals'] = 'Approvals';
$string['approvalsall'] = 'All requests';
$string['approvalsmine'] = 'Waiting for you';
$string['approvalstage'] = 'Approval stage {$a}';
$string['approvalstage_help'] = 'Without stages, credentials are issued at once. With stages, someone with the role of each stage has to approve, one stage after the other; the last approval issues the credential.

The role counts if it is assigned for the whole site or in one of the courses to complete. In a course with separate groups, it counts only for people of the own groups, unless the role may access all groups. Nobody can approve their own credential, one they have asked for, or two stages of the same credential.

Only roles with the capability "Approve credentials" are listed. If you change the template or its design, approval of the credentials that are waiting starts again.';
$string['approvalstages'] = 'Stages of approval';
$string['approve'] = 'Approve';
$string['approveddone'] = 'Requests approved: {$a}';
$string['approveselected'] = 'Approve selected';
$string['archive'] = 'Archive';
$string['archived'] = 'Archived';
$string['attempts'] = 'Attempts';
$string['backgroundcolor'] = 'Background colour';
$string['backgroundimage'] = 'Background image';
$string['backlog'] = 'Start with older credentials';
$string['backlog_help'] = 'The first file then contains all credentials in the ledger. Otherwise, only credentials that are issued or changed from now on are sent.';
$string['badtimestamp'] = 'There is a time stamp, but it is not valid.';
$string['binder'] = 'Binder for auditors';
$string['binderdocuments'] = 'Include PDF files';
$string['binderdocuments_help'] = 'Only PDF files that have been made already are included. They contain names.';
$string['binderintro'] = 'This makes a ZIP file with the credentials of a period, the approvals, the whole ledger and its time stamps. Auditors can check it without access to this site. It contains names of learners and staff, so give it only to those who may see them. The ledger notes that you made it.';
$string['binderreadme'] = 'Binder for auditors

Site: {$a->site}
Address: {$a->url}
Credentials issued from {$a->start} until before {$a->end}: {$a->count}
Made: {$a->made}

Check of the ledger on the day the binder was made
Entries: {$a->entries}
Last hash: {$a->hash}
Last time stamp: {$a->anchor}
Result:
{$a->result}

Files
credentials.csv: the credentials of the period, also revoked and erased ones
approvals.csv: who approved them
people.csv: names of the people who acted in the ledger
credentials.jsonl: the same credentials exactly as they were hashed
ledger.jsonl: all entries of the ledger, also those of other periods and issuers. They contain no names
timestamps: time stamps for entries of the ledger, as in RFC 3161
documents: PDF files, if they were asked for
check_binder.py: program that checks all of this without the site
SHA256SUMS: SHA-256 of every file

How to check
1. Unpack the ZIP file and run: python3 check_binder.py
2. Compare the last hash with a value that you got earlier or from someone else. Without one, the program cannot notice a ledger that was written again from the beginning.
3. Check the time stamps with the certificate of the authority, for example for entry 12:
openssl ts -verify -data timestamps/12.txt -in timestamps/12.tst -token_in -CAfile authority.pem
The time in the output of "openssl ts -reply -in timestamps/12.tst -token_in -text" is when that entry existed.';
$string['bold'] = 'Bold';
$string['bringforward'] = 'Bring forward';
$string['cancelorder'] = 'Cancel order';
$string['canvas'] = 'Page. Use the arrow keys to move the selected element by 1 mm, or by 0.1 mm with Shift.';
$string['cards'] = 'Data for smartcards';
$string['cardsintro'] = 'This list is for a card printer, or for whoever writes the chips of cards. It has all credentials from a template that are valid now or in their grace period, with name and ID number. Give it only to people who are allowed to have these data.';
$string['cardssince'] = 'Issued since';
$string['cardssince_help'] = 'Choose the day of the last list to get only the credentials that are new since then.';
$string['certificateexpiring'] = 'The certificate has expired or expires within 30 days. Without a valid certificate, no new PDF files are made.';
$string['certificateissuer'] = 'Certificate issued by';
$string['certificateof'] = 'Certificate of';
$string['certificateuntil'] = 'Certificate valid until';
$string['certledger:addexternal'] = 'Add own credentials from other issuers';
$string['certledger:approve'] = 'Approve credentials';
$string['certledger:checkaccess'] = 'Check by web service whether a credential counts';
$string['certledger:exportbinder'] = 'Download binders for auditors';
$string['certledger:issue'] = 'Issue credentials';
$string['certledger:legalhold'] = 'Place credentials under legal hold';
$string['certledger:manageconnections'] = 'Manage connections to other systems';
$string['certledger:managekeys'] = 'Manage signing keys';
$string['certledger:managepayments'] = 'See payments for renewals and mark them as refunded';
$string['certledger:managetemplates'] = 'Manage credential templates';
$string['certledger:managetenants'] = 'Manage tenants and their quota';
$string['certledger:orderprints'] = 'Order printed copies';
$string['certledger:reviewexternal'] = 'Review credentials from other issuers';
$string['certledger:revoke'] = 'Revoke credentials';
$string['certledger:updateprints'] = 'Report by web service on orders for printed copies';
$string['certledger:viewalerts'] = 'See and close alerts';
$string['certledger:viewledger'] = 'View issued credentials';
$string['ceucredits'] = 'Credits';
$string['ceucredits_help'] = 'Continuing education credits (CEU, CPD) that this credential is worth.';
$string['check'] = 'Check';
$string['chromiumpath'] = 'Path to Chromium';
$string['chromiumpath_desc'] = 'Full path of Chromium or Google Chrome on the server. It runs with its sandbox and has no access to the network.';
$string['clihelp'] = 'Checks the credential ledger for changes made outside of the plugin.

Prints every problem, the number of entries and the hash of the last entry. Keep that hash outside of Moodle: only with it
can you notice that the end of the ledger was cut off or that the whole ledger was written again.
Ends with status 1 if there are problems.

Options:
-h, --help    Print this help

Example:
$ sudo -u www-data php admin/tool/certledger/cli/verify_ledger.php';
$string['closealert'] = 'Close alert';
$string['code'] = 'Verification code';
$string['color'] = 'Colour';
$string['connectiondeleted'] = 'The connection was deleted.';
$string['connectionenabled'] = 'Switched on';
$string['connectionenabled_help'] = 'While a webhook is switched off, changes are not recorded for it, and messages that are already waiting are kept. Files contain everything that has changed in the meantime when the connection is switched on again.';
$string['connectionissuer'] = 'Credentials of';
$string['connectionoff'] = 'Switched off';
$string['connections'] = 'Connections';
$string['connectionsintro'] = 'Other systems can be told about credentials: HR or access control at once by webhook, regulators once a day with a file. A print service gets orders for printed copies.';
$string['connectionurl'] = 'Address';
$string['connectionurl_help'] = 'Has to start with https://. The other system answers with a status from 200 to 299 if it has accepted the data. Redirects are not followed. The security settings of this site for outgoing requests (HTTP security) apply.';
$string['copies'] = 'Copies';
$string['copylink'] = 'Copy link';
$string['coursehidden'] = 'A course that you cannot see at the moment';
$string['coursemissing'] = 'Course deleted';
$string['courses'] = 'Courses to complete';
$string['courses_help'] = 'Whoever completes all of these courses gets the credential automatically, usually within a few minutes. Leave this empty to issue it only by hand, from a file or by web service.

The rule is checked each time someone completes one of the courses. People who had already completed all of them before you set it up get nothing; use a file for them. Nobody gets a second credential while the first one is valid and cannot be renewed yet.';
$string['coursescompleted'] = 'Completed courses';
$string['createkeys'] = 'Create keys';
$string['credential'] = 'Credential';
$string['credentialcount'] = 'Credentials';
$string['credentialid'] = 'Credential ID';
$string['credits'] = 'Credits by year';
$string['creditsbyyear'] = 'Credits by year';
$string['creditsintro'] = 'Credits count in the year in which the credential was issued, also after it has expired. Credits of revoked credentials do not count.';
$string['csvdelimiter'] = 'Separator';
$string['csvhint'] = 'The first line names the columns. One of them has to be {$a->columns}; other columns are ignored. No more than {$a->max} people in one file.';
$string['damaged'] = 'The record of this credential does not match the ledger. It may have been changed. Please contact the issuer.';
$string['decision'] = 'Decision';
$string['decisionoutdated'] = 'Made before the template was changed. It no longer counts.';
$string['decisions'] = 'Decisions';
$string['default:awardedto'] = 'This certifies that';
$string['default:for'] = 'has successfully completed';
$string['default:title'] = 'Certificate';
$string['deleteconnection'] = 'Delete connection';
$string['deleteconnectionconfirm'] = 'Delete the connection "{$a}"? What still waits will not be sent.';
$string['deliveriescaption'] = 'Latest messages, up to 50. Finished ones are listed for 30 days.';
$string['delivery:erased'] = 'Personal details erased';
$string['delivery:expired'] = 'Expired';
$string['delivery:grace'] = 'Grace period has begun';
$string['delivery:issued'] = 'Issued';
$string['delivery:revoked'] = 'Revoked';
$string['deliveryaction'] = 'What has happened';
$string['description'] = 'Description';
$string['description_help'] = 'What the holder has shown or learned. Shown on the verification page.';
$string['design'] = 'Design';
$string['designintro'] = 'Move elements with the mouse or change the numbers. The preview shows the real PDF file. Credentials already issued keep their design.';
$string['designof'] = 'Design of "{$a}"';
$string['details'] = 'Details';
$string['domain'] = 'Domain';
$string['domain_help'] = 'A domain of the tenant for links to its credentials, such as certificates.example.com, without https:// and path. Leave it empty to use the address of this site.

The web server of the domain has to redirect every address to the same address at this site. This is checked when you save. The domain is part of the QR code in PDF files, which never change: if the redirect stops working or somebody else gets the domain, these codes no longer lead here.';
$string['downloadpdf'] = 'Download PDF';
$string['duplicate'] = 'Duplicate';
$string['editconnection'] = 'Edit connection';
$string['edittemplate'] = 'Edit template';
$string['edittenant'] = 'Edit tenant';
$string['elements'] = 'Elements, from back to front';
$string['encoding'] = 'Encoding';
$string['eqflevel'] = 'EQF level';
$string['eqflevel_help'] = 'Level in the European Qualifications Framework. Choose it only if the qualification has this level in a national register.';
$string['erased'] = 'Erased';
$string['eraseonrelease'] = 'Somebody has asked for the erasure of these data in the meantime. They are erased as soon as you end the legal hold.';
$string['error:alreadyheld'] = 'This credential is already under legal hold.';
$string['error:alreadyissued'] = 'This user already has a valid credential from this template.';
$string['error:alreadyrequested'] = 'A credential from this template already waits for approval for this user.';
$string['error:alreadyrevoked'] = 'This credential is already revoked.';
$string['error:archived'] = 'This template is archived.';
$string['error:binder'] = 'The ZIP file could not be made. There may not be enough space on the server.';
$string['error:bindersize'] = 'A binder can have PDF files for at most {$a} credentials. Choose a shorter period.';
$string['error:busy'] = 'The ledger is busy. Please try again.';
$string['error:ceucredits'] = 'Enter a number from 0 to 9999.';
$string['error:connectionurl'] = 'Enter a complete address that starts with https://.';
$string['error:csvcolumn'] = 'The first line of the file has to contain one of these columns: {$a}.';
$string['error:csvduplicate'] = 'Same person as in row {$a}.';
$string['error:csvgone'] = 'The file is no longer available. Please upload it again.';
$string['error:csvrows'] = 'The file has too many rows. The limit is {$a}; split the file.';
$string['error:delivery'] = 'The other system did not accept the data: {$a}';
$string['error:design'] = 'The design cannot be read. Reload the page and try again.';
$string['error:designchanged'] = 'The stored design of this credential was changed. No document can be made from it.';
$string['error:designimage'] = 'The design uses the image "{$a}", which is not among the images.';
$string['error:designtext'] = 'A text is too long. The limit is {$a} characters.';
$string['error:documentchanged'] = 'The stored PDF file is missing or does not match the ledger. Please contact the issuer.';
$string['error:domain'] = 'Enter only the name of the domain, such as certificates.example.com.';
$string['error:domainelsewhere'] = 'This domain does not lead to this site. Set up https and the redirect first. If they work in your browser, the server may not be allowed to open the address or may not trust its certificate; see "HTTP security" in the site administration and curl.cainfo in php.ini.';
$string['error:erased'] = 'The data of this credential were erased.';
$string['error:externalexpiry'] = 'This date has to be after the date of issue.';
$string['error:externalfuture'] = 'This date is in the future.';
$string['error:externalmany'] = 'You have {$a} credentials that wait for a review. Please wait until some of them have been reviewed.';
$string['error:externalown'] = 'You cannot review your own credential.';
$string['error:externalreviewed'] = 'This credential has already been reviewed.';
$string['error:feeperiod'] = 'There is no time in which the fee could be paid. Enter a number of days for renewal before the expiry or for the grace period.';
$string['error:gracedays'] = 'Enter a number from 0 to 3650.';
$string['error:image'] = '"{$a}" is not a PNG or JPEG image.';
$string['error:key'] = 'The signing key could not be created or used. Check the OpenSSL extension of PHP.';
$string['error:keywithdrawn'] = 'This key is already withdrawn.';
$string['error:needsapproval'] = 'Credentials from this template need approval.';
$string['error:neverexpires'] = 'This has no effect, as the credentials never expire. Enter a number at "Valid for (days)" first.';
$string['error:nocourses'] = 'Choose the courses to complete first.';
$string['error:nodocument'] = 'There is no PDF file for this credential.';
$string['error:noexport'] = 'There is no signed file for this credential.';
$string['error:nofile'] = 'Choose a file.';
$string['error:nokey'] = 'The site has no signing key in use. Please contact the administrator.';
$string['error:noprint'] = 'No printed copy of this credential can be ordered.';
$string['error:noreason'] = 'Say why you reject it.';
$string['error:notapprover'] = 'You cannot decide on this request.';
$string['error:notheld'] = 'This credential is not under legal hold.';
$string['error:notpayable'] = 'This renewal cannot be paid now.';
$string['error:notpdf'] = 'This is not a PDF file.';
$string['error:nowallet'] = 'This credential cannot be added to this wallet.';
$string['error:ownalert'] = 'You cannot close an alert about yourself. Someone else has to look at it.';
$string['error:paymentused'] = 'This payment has already been used or refunded.';
$string['error:period'] = 'This date has to be after the first one.';
$string['error:printclosed'] = 'This order can no longer be changed.';
$string['error:printunknown'] = 'There is no such order, or the status is not "shipped" or "failed".';
$string['error:proctoringhash'] = 'Enter a SHA-256 value: 64 characters, 0 to 9 and a to f.';
$string['error:proctoringreference'] = 'Enter the ID of the session, up to {$a} characters without HTML.';
$string['error:quota'] = 'The prepaid credentials of this issuer are used up.';
$string['error:quotaamount'] = 'Enter a number from -{$a} to {$a}.';
$string['error:quotanegative'] = 'You cannot take away more than what is left ({$a}).';
$string['error:renderer'] = 'The PDF file could not be made. Please try again later or contact the administrator.';
$string['error:renewaldays'] = 'Enter 0 or a number that is smaller than "Valid for (days)".';
$string['error:renewalfee'] = 'Enter a number from 0 to 999999.';
$string['error:reports'] = 'Not all files could be sent. The reasons are on the page "Connections".';
$string['error:requestchanged'] = 'The request or its template has changed in the meantime. Please look at it again.';
$string['error:signature'] = 'The PDF file could not be signed. Please try again later or contact the administrator.';
$string['error:skill'] = 'This line is not an address from ESCO followed by a name: {$a}';
$string['error:skillcount'] = 'Enter at most {$a} terms.';
$string['error:stagesneeded'] = 'Credentials from this template are waiting for approval. Keep at least one stage until all of them are decided.';
$string['error:tenantcolor'] = 'Enter a colour as # and six characters, such as #0f6cbf.';
$string['error:tenanturl'] = 'Enter a complete address that starts with https:// or http://.';
$string['error:token'] = 'The token may only contain letters, numbers and signs of the English alphabet, without spaces.';
$string['error:toolarge'] = 'The file is too large. The limit is {$a}.';
$string['error:upload'] = 'The file did not arrive. Please try again.';
$string['error:user'] = 'Choose an active user.';
$string['error:userambiguous'] = 'More than one user matches.';
$string['error:userinactive'] = 'This user account is not active.';
$string['error:usernotfound'] = 'No user matches.';
$string['error:validitydays'] = 'Enter a number from 0 to 36500.';
$string['error:wallet'] = 'This did not work. Please try again later or contact the administrator.';
$string['event:binder_exported'] = 'Binder for auditors downloaded';
$string['event:cards_exported'] = 'Data for smartcards downloaded';
$string['event:connection_created'] = 'Connection created';
$string['event:connection_deleted'] = 'Connection deleted';
$string['event:connection_updated'] = 'Connection updated';
$string['event:courses_reset'] = 'Course results deleted for renewal';
$string['event:credential_issued'] = 'Credential issued';
$string['event:credential_revoked'] = 'Credential revoked';
$string['event:document_created'] = 'Credential PDF created';
$string['event:external_added'] = 'External credential added';
$string['event:external_deleted'] = 'External credential deleted';
$string['event:external_reviewed'] = 'External credential reviewed';
$string['event:legal_hold_released'] = 'Legal hold ended';
$string['event:legal_hold_set'] = 'Legal hold placed';
$string['event:print_ordered'] = 'Printed copy ordered';
$string['event:print_updated'] = 'Order for a printed copy ended';
$string['event:quota_changed'] = 'Quota of a tenant changed';
$string['event:renewal_paid'] = 'Renewal paid';
$string['event:renewal_refunded'] = 'Payment for a renewal marked as refunded';
$string['event:report_exported'] = 'List of credentials downloaded';
$string['event:report_sent'] = 'List of credentials sent';
$string['event:request_created'] = 'Credential requested';
$string['event:request_signed'] = 'Credential request decided';
$string['event:signing_key_created'] = 'Signing key created';
$string['event:signing_key_withdrawn'] = 'Signing key withdrawn';
$string['event:template_created'] = 'Credential template created';
$string['event:template_updated'] = 'Credential template updated';
$string['event:tenant_created'] = 'Tenant created';
$string['event:tenant_updated'] = 'Tenant updated';
$string['expireson'] = 'Expires on';
$string['expirynotices'] = 'Messages before expiry';
$string['expirynotices_desc'] = 'How many days before the expiry of a credential its holder gets a message, separated by commas. If this is empty, there is only a message when it has expired.';
$string['exportcommand'] = 'Program that sends files';
$string['exportcommand_desc'] = 'For regulators that do not accept files by https, for example with SFTP. The program gets the CSV file on its input, and the ID of the connection and the name of the file as arguments. It has five minutes and ends with status 0 if the file was sent. Once it is entered here, it can be chosen in a connection.';
$string['exporthint'] = 'The file has all credentials issued in this year, including expired and revoked ones, with name, ID number, credits, dates, status and code. It contains personal data.';
$string['exportyear'] = 'Download the credentials of this year as';
$string['external:accepted'] = 'The credential was accepted.';
$string['external:rejected'] = 'The credential was rejected.';
$string['externaladded'] = 'The credential was added. You get a message when it has been reviewed.';
$string['externalcredentials'] = 'Credentials from other issuers';
$string['externalfile'] = 'Certificate';
$string['externalfile_help'] = 'The certificate as a PDF file or as a picture (PNG, JPEG). Only you and the people who review it can open it.';
$string['externalhint'] = 'These were not issued here. "Accepted" means that someone has compared the details with the file.';
$string['externalintro'] = 'Add a certificate that you got elsewhere. Someone will compare your details with the file. After that, they can no longer be changed.';
$string['externalopen'] = 'Open file';
$string['externalreference'] = 'Number of the certificate';
$string['failedcount'] = 'Failed: {$a}';
$string['feeaccountid'] = 'Payment account';
$string['feeaccountid_help'] = 'The account that receives the money. Accounts and payment gateways are set up in the site administration under "Payments".';
$string['feesummary'] = 'Fee for renewal: {$a}';
$string['fields'] = 'Insert a field';
$string['file'] = 'Image';
$string['fill'] = 'Fill colour';
$string['filled'] = 'Filled';
$string['font'] = 'Font';
$string['font:mono'] = 'Fixed width';
$string['font:sans'] = 'Sans serif';
$string['font:serif'] = 'Serif';
$string['fontsize'] = 'Font size (pt)';
$string['format'] = 'Format';
$string['format:a4landscape'] = 'A4 landscape';
$string['format:a4portrait'] = 'A4 portrait';
$string['format:cr80'] = 'Card (CR80, 85.6 × 54 mm)';
$string['format:letterlandscape'] = 'Letter landscape';
$string['format:letterportrait'] = 'Letter portrait';
$string['frameworks'] = 'European frameworks';
$string['googleissuerid'] = 'Google Wallet: issuer ID';
$string['googleissuerid_desc'] = 'The number of your issuer account in the Google Pay & Wallet Console.';
$string['googlekeyfile'] = 'Google Wallet: path to the key';
$string['googlekeyfile_desc'] = 'Full path on the server of the key (JSON) of a service account that may use your issuer account. Keep it outside of the web folder. If this is empty, there are no passes for Google Wallet.';
$string['gracedays'] = 'Grace period (days)';
$string['gracedays_help'] = 'Number of days after the expiry in which a credential is shown as "In grace period" instead of "Expired". 0 means that there is none. Changes apply to new credentials only.';
$string['gracesummary'] = 'Grace period: {$a} days';
$string['graceuntil'] = 'Grace period until';
$string['gradeof'] = '{$a->course}: {$a->grade} of {$a->max}';
$string['height'] = 'Height (mm)';
$string['holder'] = 'Holder';
$string['holdreleased'] = 'The legal hold has ended.';
$string['holdset'] = 'The credential is under legal hold.';
$string['images'] = 'Images';
$string['images_help'] = 'PNG or JPEG files for logos, signatures and backgrounds. Save the design after adding files; then they can be chosen in the studio.';
$string['import'] = 'Issue from a file';
$string['importconfirm'] = 'Issue now';
$string['importdone'] = 'Credentials issued from "{$a->template}": {$a->count}';
$string['importdoneapproval'] = 'Requests for approval from "{$a->template}": {$a->count}';
$string['importmore'] = 'And {$a} more.';
$string['importpreview'] = 'Credentials to be issued from "{$a->template}": {$a->count}. Nothing has been issued yet.';
$string['importpreviewapproval'] = 'Credentials from "{$a->template}" that will wait for approval: {$a->count}. Nothing has been requested yet.';
$string['importproblems'] = 'Rows that are left out: {$a}';
$string['importquota'] = 'The issuer has only {$a} prepaid credentials left. The other rows will be left out.';
$string['issuecredential'] = 'Issue credential';
$string['issued'] = 'The credential was issued.';
$string['issuedfrom'] = 'Issued from';
$string['issuedon'] = 'Issued on';
$string['issueduntil'] = 'Issued until';
$string['issuer'] = 'Issuer';
$string['issueraddress'] = 'Address of the issuer and its public keys';
$string['italic'] = 'Italic';
$string['key'] = 'Key';
$string['keycreated'] = 'Created';
$string['keyended'] = 'In use until';
$string['keys'] = 'Signing keys';
$string['keyscreated'] = 'New keys were created. They are used from now on.';
$string['keysinsecure'] = 'The address of this site does not start with https. Verifiers may refuse its credentials.';
$string['keysintro'] = 'With signing keys, learners can download their credentials as signed files: Open Badges 3.0 and SD-JWT. Others can check these files without asking this site who the credential belongs to. The address of the site is part of every file, so it must not change.';
$string['keysmissing'] = 'A key in use was withdrawn. Learners cannot download signed files until you create new keys.';
$string['keystatus:active'] = 'In use';
$string['keystatus:retired'] = 'Replaced';
$string['keystatus:withdrawn'] = 'Withdrawn';
$string['keywithdrawn'] = 'The key was withdrawn.';
$string['lastfile'] = 'Last file sent';
$string['lastorder'] = 'Last order sent';
$string['ledger'] = 'Issued credentials';
$string['ledgeranchored'] = 'Last time stamp of the ledger';
$string['ledgerchecked'] = 'Last check of the ledger';
$string['ledgerintact'] = 'The ledger is intact.';
$string['ledgerproblem:credential'] = 'Credential {$a}: does not match the chain';
$string['ledgerproblem:credentialgone'] = 'Credential {$a}: deleted from the database';
$string['ledgerproblem:decisions'] = 'Decisions on requests: not as many records as in the chain';
$string['ledgerproblem:document'] = 'Credential {$a}: document changed or missing';
$string['ledgerproblem:entry'] = 'Entry {$a}: changed';
$string['ledgerproblem:entryorder'] = 'Entry {$a}: does not follow the entry before it';
$string['ledgerproblem:external'] = 'External credential {$a}: does not match the chain';
$string['ledgerproblem:externalgone'] = 'External credential {$a}: deleted from the database';
$string['ledgerproblem:key'] = 'Key {$a}: does not match the chain';
$string['ledgerproblem:keygone'] = 'Key {$a}: deleted from the database';
$string['ledgerproblem:quota'] = 'Tenant {$a}: quota does not match the chain';
$string['ledgerproblem:request'] = 'Request {$a}: does not match the chain';
$string['ledgerproblem:requests'] = 'Requests: not as many records as in the chain';
$string['ledgerproblem:requestserased'] = 'Requests: not as many erased as in the chain';
$string['ledgerproblem:stamp'] = 'Time stamp for entry {$a}: not valid';
$string['ledgerproblem:stamped'] = 'Entry {$a->entry}: changed or deleted after its time stamp of {$a->time}';
$string['ledgerproblem:tenantgone'] = 'Tenant {$a}: deleted from the database';
$string['legalhold'] = 'Legal hold';
$string['lifecycle'] = 'Expiry and renewal';
$string['line'] = 'Line width (mm)';
$string['linkcopied'] = 'Link copied';
$string['linkedin'] = 'LinkedIn';
$string['linkedin_desc'] = 'People get a link to add a valid credential to their LinkedIn profile. Name, dates and verification code are sent to LinkedIn when they open it. Needs public verification.';
$string['linkedinadd'] = 'Add to LinkedIn';
$string['logo'] = 'Logo';
$string['logo_help'] = 'PNG or JPEG file, shown on the verification page. To have it in PDF files, add it to the design of the template.';
$string['markrefunded'] = 'Mark as refunded';
$string['message:alertsubject'] = 'New alerts about credentials';
$string['message:approvals'] = 'Credentials that wait for your approval: {$a->count}
{$a->url}';
$string['message:coursesreset'] = 'You can now renew your credential "{$a->credential}" from {$a->issuer}. It expires on {$a->expires}.

Please complete these courses again: {$a->courses}. Your earlier results in them were deleted for this.

Your credentials: {$a->url}';
$string['message:coursesresetsubject'] = 'Renew your credential: {$a->credential}';
$string['message:expired'] = 'Your credential "{$a->credential}" from {$a->issuer} has expired.

{$a->renewal}

Your credentials: {$a->url}';
$string['message:expiredsubject'] = 'Credential expired: {$a->credential}';
$string['message:expiring'] = 'Your credential "{$a->credential}" from {$a->issuer} expires on {$a->expires}.

{$a->renewal}

Your credentials: {$a->url}';
$string['message:expiringsubject'] = 'Credential expires soon: {$a->credential}';
$string['message:externalaccepted'] = 'Your credential "{$a->credential}" from another issuer was accepted.

{$a->message}

Your credentials: {$a->url}';
$string['message:externalacceptedsubject'] = 'Credential accepted: {$a->credential}';
$string['message:externalrejected'] = 'Your credential "{$a->credential}" from another issuer was not accepted.

{$a->message}

Your credentials: {$a->url}';
$string['message:externalrejectedsubject'] = 'Credential not accepted: {$a->credential}';
$string['message:grace'] = 'Your credential "{$a->credential}" from {$a->issuer} expired on {$a->expires}. The grace period ends on {$a->graceuntil}.

{$a->renewal}

Your credentials: {$a->url}';
$string['message:gracesubject'] = 'Credential in grace period: {$a->credential}';
$string['message:issued'] = 'You have received the credential "{$a->credential}" from {$a->issuer}.

See and share your credentials: {$a->url}';
$string['message:issuedsubject'] = 'New credential: {$a->credential}';
$string['message:renewalask'] = 'If you need a new one, ask the issuer how to renew it.';
$string['message:renewalfee'] = 'The renewal costs {$a->cost}. You can pay on the page "My credentials".';
$string['message:renewallater'] = 'You can renew it from {$a->date} by completing these courses again: {$a->courses}. Your results in them, such as attempts, submissions and grades, are deleted on that day. Save what you want to keep before.';
$string['message:renewalnow'] = 'To renew it, complete these courses again: {$a->courses}.';
$string['message:renewalpaylater'] = 'You can renew it from {$a->date} on the page "My credentials". This costs {$a->cost}.';
$string['message:renewalpaynow'] = 'You can renew it on the page "My credentials". This costs {$a->cost}.';
$string['message:revoked'] = 'Your credential "{$a->credential}" from {$a->issuer} was revoked.

Reason: {$a->reason}

Your credentials: {$a->url}';
$string['message:revokedsubject'] = 'Credential revoked: {$a->credential}';
$string['message:vault'] = 'Credentials from other issuers that wait for a review: {$a->count}
{$a->url}';
$string['message:waitingsubject'] = 'Credentials are waiting for you';
$string['messageprovider:alert'] = 'Something about credentials needs your attention';
$string['messageprovider:approvalneeded'] = 'Credentials wait for your approval or review';
$string['messageprovider:credentialexpiring'] = 'One of your credentials expires or can be renewed';
$string['messageprovider:credentialissued'] = 'You received a credential';
$string['messageprovider:credentialrevoked'] = 'One of your credentials was revoked';
$string['messageprovider:externalreviewed'] = 'Your external credential was reviewed';
$string['mycredentials'] = 'My credentials';
$string['myrequests'] = 'Waiting or not approved';
$string['newconnection'] = 'New connection';
$string['newtemplate'] = 'New template';
$string['newtenant'] = 'New tenant';
$string['nextattempt'] = 'Next attempt: {$a}';
$string['noalerts'] = 'There are no alerts.';
$string['nobodyapproves'] = 'Nobody can approve this stage at the moment, so the request keeps waiting. Assign the role of the stage to someone. In a course with separate groups, this person needs a common group with the recipient or the right to access all groups.';
$string['noconnections'] = 'There are no connections.';
$string['nocredentials'] = 'You have no credentials yet.';
$string['nocredits'] = 'Nobody has received credits in this year.';
$string['nodeliveries'] = 'Nothing was sent in the last 30 days.';
$string['noexternal'] = 'Nobody has added credentials from other issuers yet.';
$string['noimage'] = 'None';
$string['noissues'] = 'No credentials have been issued yet.';
$string['nopayments'] = 'Nobody has paid for a renewal yet.';
$string['noprints'] = 'No printed copies have been ordered.';
$string['norequests'] = 'No requests.';
$string['nosignature'] = 'The file has no signature.';
$string['note'] = 'Internal note';
$string['note_help'] = 'Not shown to the public. It is part of the data the recipient gets with a privacy export.';
$string['notemplates'] = 'There are no templates in use yet.';
$string['notenants'] = 'There are no tenants. All credentials are issued in the name of the site.';
$string['notfound'] = 'There is no credential with this code. Check that you entered all 32 characters.';
$string['oid4vci'] = 'Digital identity wallets';
$string['oid4vci_desc'] = 'Learners can add credentials to wallets that support OpenID for Verifiable Credential Issuance 1.0 and SD-JWT. This needs https, signing keys and two addresses on the web server. See "Signing keys" and the README.';
$string['openbadge'] = 'Open Badge 3.0';
$string['openbadge:json'] = 'Download Open Badge (JSON)';
$string['openbadge:jwt'] = 'Download Open Badge (JWT)';
$string['openbadgeintro'] = 'For badge collections and most verifiers. It contains your name. If a service does not take one of the files, try the other.';
$string['opensinnewwindow'] = 'opens in a new window';
$string['orderprint'] = 'Order printed copy';
$string['orderprintintro'] = '"{$a->credential}" for {$a->recipient} will be printed by {$a->service}. The print service gets the print file, the name and the address.';
$string['p12file'] = 'Path to the .p12 file';
$string['p12file_desc'] = 'Full path on the server of the file with key, certificate and the certificates of the authorities above (PKCS #12, .p12 or .pfx). Keep it outside of the web folder; the web server and cron have to be able to read it.';
$string['p12password'] = 'Password of the .p12 file';
$string['p12password_desc'] = 'Stored encrypted.';
$string['parcelname'] = 'Name on the parcel';
$string['passcheck'] = 'Check this credential';
$string['paymentid'] = 'Payment ID';
$string['payments'] = 'Payments for renewals';
$string['paymentsintro'] = 'A payment is used up when the next credential is issued. If it was paid twice or the credential cannot be renewed, return the money with the payment service, then mark the payment as refunded here.';
$string['payrenewal'] = 'Pay for renewal';
$string['pdf'] = 'PDF';
$string['pdffile'] = 'PDF file';
$string['pdfproblem'] = 'PDF files cannot be signed, so no new ones are made.';
$string['pdfsignature'] = 'Signature of PDF files';
$string['pdfsignature_desc'] = 'PDF files can be signed with a certificate of your organisation (PAdES), so that programs such as Adobe Acrobat show who issued them and warn about changes. This applies to files made from now on. If signing fails, no file is made and cron tries again. State of the certificate and a test: <em>Signing keys</em>.';
$string['pdfsigner'] = 'Sign PDF files';
$string['pdfsigner:command'] = 'With a program on the server (HSM, cloud service)';
$string['pdfsigner:none'] = 'No';
$string['pdfsigner:p12'] = 'With a .p12 file';
$string['pdfsigner_desc'] = 'A program can use a key that never leaves its hardware.';
$string['pdfunsigned'] = 'PDF files are not signed. An administrator can change this in the settings.';
$string['personal'] = 'Send name and email address';
$string['personal_help'] = 'Without this, messages contain only the user ID and the ID number of the recipient.';
$string['pin'] = 'PIN';
$string['pinhint'] = 'You get the PIN from the person the credential belongs to.';
$string['pinpaused'] = 'Too many wrong attempts. Please try again in {$a} minutes.';
$string['pinrenewed'] = 'You have a new PIN. The old one no longer works.';
$string['pinshare'] = 'Your name is shown only to people who also enter this PIN. Give it to those who may see your name.';
$string['pinwrong'] = 'The PIN is wrong.';
$string['pluginname'] = 'Credential ledger';
$string['postaladdress'] = 'Postal address';
$string['postaladdress_help'] = 'With postcode and country. It is deleted when the copy has been shipped or the order is cancelled.';
$string['preview'] = 'Preview PDF';
$string['previewprint'] = 'Preview with crop marks';
$string['printcancelled'] = 'The order was cancelled.';
$string['printedcopy'] = 'Printed copy, ordered on {$a}';
$string['printfile'] = 'Print file';
$string['printordered'] = 'The order will be sent the next time cron runs.';
$string['prints'] = 'Printed copies';
$string['printsintro'] = 'Order printed copies in the ledger. The status here is what the print service has reported.';
$string['privacy:actions'] = 'Actions in the ledger';
$string['privacy:decisions'] = 'Decisions on requests';
$string['privacy:metadata:core_files'] = 'The PDF file of a credential contains the name of the recipient. Certificates from other issuers are stored as files as well. Both are deleted on erasure.';
$string['privacy:metadata:core_payment'] = 'Payments for renewals are stored by the payment subsystem.';
$string['privacy:metadata:googlewallet'] = 'Google Wallet receives data only when the recipient chooses to add a credential to it.';
$string['privacy:metadata:googlewallet:credential'] = 'Name, issuer, dates, code and address of the credential';
$string['privacy:metadata:googlewallet:person'] = 'Name of the recipient';
$string['privacy:metadata:linkedin'] = 'LinkedIn receives data only when the recipient opens the link to add a credential to their profile.';
$string['privacy:metadata:linkedin:code'] = 'Verification code and address of the public page';
$string['privacy:metadata:linkedin:credential'] = 'Name, issuer and dates of the credential';
$string['privacy:metadata:printservice'] = 'If staff order a printed copy, the print service gets the file and the postal address.';
$string['privacy:metadata:printservice:address'] = 'Postal address';
$string['privacy:metadata:printservice:credential'] = 'The credential as a file for printing, with its code';
$string['privacy:metadata:printservice:recipient'] = 'Name on the parcel';
$string['privacy:metadata:regulator'] = 'If a connection for files is set up, a regulator or professional body gets a list of new and changed credentials.';
$string['privacy:metadata:regulator:credential'] = 'Name, issuer, credits, dates, status and code of the credential';
$string['privacy:metadata:regulator:person'] = 'Name and ID number of the recipient';
$string['privacy:metadata:timestamp'] = 'If a time stamp authority is set up, it confirms when a PDF file was signed and when an entry of the ledger existed.';
$string['privacy:metadata:timestamp:hash'] = 'A hash of the signature or the entry. It does not say anything about people.';
$string['privacy:metadata:tool_certledger_alerts'] = 'Alerts for staff about unusual actions and problems';
$string['privacy:metadata:tool_certledger_alerts:closedby'] = 'Who closed the alert';
$string['privacy:metadata:tool_certledger_alerts:details'] = 'How many credentials the person issued or revoked';
$string['privacy:metadata:tool_certledger_alerts:kind'] = 'What the alert is about';
$string['privacy:metadata:tool_certledger_alerts:timeclosed'] = 'When it was closed';
$string['privacy:metadata:tool_certledger_alerts:timecreated'] = 'When it was opened';
$string['privacy:metadata:tool_certledger_alerts:userid'] = 'The member of staff it is about';
$string['privacy:metadata:tool_certledger_claims'] = 'Personal details of a credential. They are deleted on erasure.';
$string['privacy:metadata:tool_certledger_claims:disclosure'] = 'The detail itself, such as the name of the recipient';
$string['privacy:metadata:tool_certledger_claims:name'] = 'Kind of detail';
$string['privacy:metadata:tool_certledger_deliveries'] = 'Messages to other systems about a credential, without their content';
$string['privacy:metadata:tool_certledger_deliveries:action'] = 'What has happened to the credential';
$string['privacy:metadata:tool_certledger_deliveries:status'] = 'Whether the message was delivered';
$string['privacy:metadata:tool_certledger_deliveries:timecreated'] = 'When it has happened';
$string['privacy:metadata:tool_certledger_external'] = 'Credentials from other issuers. They are deleted on erasure.';
$string['privacy:metadata:tool_certledger_external:disclosure'] = 'What was reviewed, with a random value, to compare it with the ledger';
$string['privacy:metadata:tool_certledger_external:issuer'] = 'Who issued it';
$string['privacy:metadata:tool_certledger_external:message'] = 'Message from the reviewer';
$string['privacy:metadata:tool_certledger_external:name'] = 'Name of the credential';
$string['privacy:metadata:tool_certledger_external:reference'] = 'Number of the certificate';
$string['privacy:metadata:tool_certledger_external:reviewerid'] = 'Who reviewed it';
$string['privacy:metadata:tool_certledger_external:status'] = 'Whether it was accepted';
$string['privacy:metadata:tool_certledger_external:timecreated'] = 'When it was added';
$string['privacy:metadata:tool_certledger_external:timeexpires'] = 'When it expires';
$string['privacy:metadata:tool_certledger_external:timeissued'] = 'When it was issued';
$string['privacy:metadata:tool_certledger_external:timereviewed'] = 'When it was reviewed';
$string['privacy:metadata:tool_certledger_external:userid'] = 'The holder';
$string['privacy:metadata:tool_certledger_issues'] = 'Issued credentials';
$string['privacy:metadata:tool_certledger_issues:code'] = 'Verification code';
$string['privacy:metadata:tool_certledger_issues:credits'] = 'Credits';
$string['privacy:metadata:tool_certledger_issues:eraseonrelease'] = 'Whether erasure was asked for during a legal hold';
$string['privacy:metadata:tool_certledger_issues:filehash'] = 'SHA-256 of the PDF file';
$string['privacy:metadata:tool_certledger_issues:graceuntil'] = 'When the grace period ends';
$string['privacy:metadata:tool_certledger_issues:holdnote'] = 'Internal note on the legal hold';
$string['privacy:metadata:tool_certledger_issues:legalhold'] = 'Whether the data must not be erased because of a legal hold';
$string['privacy:metadata:tool_certledger_issues:payload'] = 'The credential as it was issued, without personal details';
$string['privacy:metadata:tool_certledger_issues:pin'] = 'The PIN that shows the name on the verification page, encrypted';
$string['privacy:metadata:tool_certledger_issues:pinfailures'] = 'Number of wrong PINs entered in a row';
$string['privacy:metadata:tool_certledger_issues:pinpauseduntil'] = 'Until when no PIN can be entered';
$string['privacy:metadata:tool_certledger_issues:revocationnote'] = 'Internal note on the revocation';
$string['privacy:metadata:tool_certledger_issues:revocationreason'] = 'Why it was revoked';
$string['privacy:metadata:tool_certledger_issues:status'] = 'Whether the credential is revoked';
$string['privacy:metadata:tool_certledger_issues:statusindex'] = 'Position in the published list of revoked credentials';
$string['privacy:metadata:tool_certledger_issues:timeexpires'] = 'When it expires';
$string['privacy:metadata:tool_certledger_issues:timeissued'] = 'When it was issued';
$string['privacy:metadata:tool_certledger_issues:timerevoked'] = 'When it was revoked';
$string['privacy:metadata:tool_certledger_issues:userid'] = 'The recipient';
$string['privacy:metadata:tool_certledger_log'] = 'Log of all actions. It proves that credentials were not changed, so its entries are not deleted.';
$string['privacy:metadata:tool_certledger_log:action'] = 'What was done';
$string['privacy:metadata:tool_certledger_log:actorid'] = 'Who issued, revoked or erased a credential';
$string['privacy:metadata:tool_certledger_log:timecreated'] = 'When it was done';
$string['privacy:metadata:tool_certledger_notices'] = 'Messages about the expiry of a credential. They are deleted on erasure.';
$string['privacy:metadata:tool_certledger_notices:kind'] = 'Kind of message, or that courses were reset';
$string['privacy:metadata:tool_certledger_notices:timecreated'] = 'When this was done';
$string['privacy:metadata:tool_certledger_offers'] = 'Offers of a credential to a wallet. They are deleted when they were used, or a day after they have expired.';
$string['privacy:metadata:tool_certledger_offers:failures'] = 'Number of wrong PINs';
$string['privacy:metadata:tool_certledger_offers:timecreated'] = 'When the recipient made the offer';
$string['privacy:metadata:tool_certledger_offers:timeexpires'] = 'When it ends';
$string['privacy:metadata:tool_certledger_payments'] = 'Payments for the renewal of credentials';
$string['privacy:metadata:tool_certledger_payments:paymentid'] = 'ID of the payment in the payment subsystem';
$string['privacy:metadata:tool_certledger_payments:status'] = 'Whether the payment was used or refunded';
$string['privacy:metadata:tool_certledger_payments:timecreated'] = 'When it was paid';
$string['privacy:metadata:tool_certledger_prints'] = 'Orders for printed copies';
$string['privacy:metadata:tool_certledger_prints:address'] = 'Postal address, until the copy has been shipped';
$string['privacy:metadata:tool_certledger_prints:copies'] = 'Number of copies';
$string['privacy:metadata:tool_certledger_prints:problem'] = 'What went wrong';
$string['privacy:metadata:tool_certledger_prints:recipient'] = 'Name on the parcel';
$string['privacy:metadata:tool_certledger_prints:status'] = 'Status of the order';
$string['privacy:metadata:tool_certledger_prints:timeclosed'] = 'When the order ended';
$string['privacy:metadata:tool_certledger_prints:timecreated'] = 'When it was ordered';
$string['privacy:metadata:tool_certledger_prints:tracking'] = 'Number or address to follow the parcel';
$string['privacy:metadata:tool_certledger_requests'] = 'Requests for credentials that need approval';
$string['privacy:metadata:tool_certledger_requests:claims'] = 'User ID of the recipient, course grades and reference to a proctoring session. Deleted on erasure.';
$string['privacy:metadata:tool_certledger_requests:origin'] = 'How the request came about';
$string['privacy:metadata:tool_certledger_requests:requesterid'] = 'Who asked for the credential';
$string['privacy:metadata:tool_certledger_requests:status'] = 'What became of the request';
$string['privacy:metadata:tool_certledger_requests:timeclosed'] = 'When it was decided';
$string['privacy:metadata:tool_certledger_requests:timecreated'] = 'When it was made';
$string['privacy:metadata:tool_certledger_requests:userid'] = 'The recipient';
$string['privacy:metadata:tool_certledger_signoffs'] = 'Decisions of approvers. They are part of the ledger, so they are not deleted.';
$string['privacy:metadata:tool_certledger_signoffs:decision'] = 'Whether the request was approved';
$string['privacy:metadata:tool_certledger_signoffs:note'] = 'Internal note. Deleted when the data of the recipient is erased.';
$string['privacy:metadata:tool_certledger_signoffs:timecreated'] = 'When it was decided';
$string['privacy:metadata:tool_certledger_signoffs:userid'] = 'Who decided';
$string['privacy:metadata:wallet'] = 'A digital identity wallet receives a credential only when the recipient has scanned the offer with it and entered the PIN.';
$string['privacy:metadata:wallet:credential'] = 'Name, description, issuer and dates of the credential';
$string['privacy:metadata:wallet:person'] = 'Name and user ID of the recipient';
$string['privacy:metadata:webhook'] = 'If a webhook is set up, another system, such as HR or access control, is told when a credential is issued, revoked or erased or expires.';
$string['privacy:metadata:webhook:contact'] = 'Name and email address of the recipient, if this is switched on for the webhook';
$string['privacy:metadata:webhook:credential'] = 'Name, issuer, dates, status and code of the credential';
$string['privacy:metadata:webhook:person'] = 'User ID and ID number of the recipient';
$string['problem'] = 'Problem';
$string['problem:certificatedate'] = 'The certificate has expired or is not valid yet';
$string['problem:credentialgone'] = 'The credential was deleted from the database';
$string['problem:nocertificate'] = 'There is no certificate in the file';
$string['problem:nostamp'] = 'No time stamp: {$a}';
$string['problem:notexecutable'] = 'Not executable: {$a}';
$string['problem:notreadable'] = 'Cannot be read: {$a}';
$string['problem:p12'] = 'The .p12 file cannot be opened: {$a}';
$string['problem:passtype'] = 'This is not a certificate for a Pass Type ID';
$string['problem:pdfannotations'] = 'The annotations of the page cannot be read';
$string['problem:pdfencrypted'] = 'The PDF file is encrypted or was saved more than once';
$string['problem:pdfform'] = 'The PDF file has a form or a signature';
$string['problem:pdfincomplete'] = 'The PDF file is incomplete';
$string['problem:pdfmissing'] = 'Not found in the PDF file: {$a}';
$string['problem:pdfnopage'] = 'The PDF file has no page';
$string['problem:pdfnotsigned'] = 'PDF files are not signed';
$string['problem:pdfobject'] = 'Object {$a} cannot be read';
$string['problem:pdftable'] = 'The PDF file has no plain table of objects';
$string['problem:serviceaccount'] = 'This is not the key of a service account (JSON)';
$string['problem:serviceaccountkey'] = 'The key of the service account cannot be read: {$a}';
$string['problem:signaturelong'] = 'The signature is too long';
$string['problem:signaturemismatch'] = 'The signature does not match the certificate';
$string['problem:signatureunconfirmed'] = 'The signature could not be confirmed';
$string['problem:stampinvalid'] = 'The time stamp is not valid';
$string['problem:stampother'] = 'The time stamp belongs to another request';
$string['problem:stamprefused'] = 'The time stamp was refused with status {$a}';
$string['problem:stampunreadable'] = 'The time stamp cannot be read: {$a}';
$string['problem:wwdr'] = 'The intermediate certificate of Apple (WWDR) is missing';
$string['problem:zip'] = 'The ZIP file cannot be written';
$string['proctoring'] = 'Proctoring';
$string['proctoringhash'] = 'SHA-256 of the report';
$string['proctoringhash_help'] = 'The SHA-256 value of the report on the session. It proves later that the report was not changed. The report itself stays in the other system.';
$string['proctoringreference'] = 'ID of the session';
$string['proctoringreference_help'] = 'The ID that the proctoring system has given to the supervised session. It is not shown to the public and is deleted together with the name on erasure.';
$string['publicverify'] = 'Public verification';
$string['publicverify_desc'] = 'Anyone who has the code of a credential can check it without logging in. If this is off, only people who can view the ledger can check credentials.';
$string['quota'] = 'Quota';
$string['quotaamount'] = 'Add credentials';
$string['quotaamount_help'] = 'How many prepaid credentials to add. Enter a negative number to take some away. Enter 0 to change only the limit.';
$string['quotabalance'] = 'Prepaid credentials left: {$a}';
$string['quotachange'] = 'Change';
$string['quotachanges'] = 'Changes';
$string['quotaleft'] = 'Prepaid credentials left';
$string['quotalimited'] = 'Limited to prepaid credentials';
$string['quotalimited_help'] = 'Each credential that is issued uses up one. A revocation does not give it back. When none are left, nothing more is issued: credentials for completed courses wait until you add more, and in all other cases there is a message.';
$string['quotaof'] = 'Quota of "{$a}"';
$string['quotareference'] = 'Reference';
$string['quotareference_help'] = 'Such as the number of an invoice. It is recorded in the ledger and can never be deleted, so do not enter personal details.';
$string['quotaunlimited'] = 'This tenant can issue any number of credentials.';
$string['quotausedup'] = 'Used up';
$string['reason'] = 'Reason';
$string['reason:error'] = 'Issued by mistake';
$string['reason:fraud'] = 'Obtained by deception';
$string['reason:other'] = 'Other';
$string['reason:superseded'] = 'Replaced by a newer credential';
$string['reason:withdrawn'] = 'Qualification withdrawn';
$string['reason_help'] = 'Shown to everyone who checks the credential.';
$string['recipient'] = 'Recipient';
$string['recipientid'] = 'User ID on this site';
$string['refundnoted'] = 'The payment is marked as refunded.';
$string['reject'] = 'Reject';
$string['releasehold'] = 'End legal hold';
$string['releaseholdintro'] = '"{$a->credential}" of {$a->recipient} is under legal hold. After that, its data can be erased again.';
$string['removetoken'] = 'Remove the stored token';
$string['renderer'] = 'PDF made by';
$string['renderer:builtin'] = 'Moodle (TCPDF)';
$string['renderer:chromium'] = 'Chromium';
$string['renderer:weasyprint'] = 'WeasyPrint';
$string['renderer_desc'] = 'The built-in way needs nothing else and is enough for most languages. Chromium and WeasyPrint use the fonts installed on the server, for example for Chinese, Japanese or Korean. If the program fails, cron tries again later. Files that exist already do not change.';
$string['renewaldays'] = 'Renewal before expiry (days)';
$string['renewaldays_help'] = 'How many days before the expiry a new credential can be issued while the old one is still valid. 0 means that this is possible only after the expiry. The new credential is valid from the day of issue. This applies to credentials already issued as well.';
$string['renewalearly'] = 'You can renew this credential from {$a->date}. The renewal costs {$a->cost}.';
$string['renewalfee'] = 'Fee for renewal';
$string['renewalfee_help'] = 'If this is not 0, holders pay on the page "My credentials" for the next credential. The first one is free.

* Without courses in the template, the new credential is issued, or approval is asked for, as soon as the holder has paid. This is possible from the beginning of the renewal period until the credential or its grace period ends.
* With courses, the holder has to complete them again and to pay, in any order.

Staff can still issue credentials without payment.';
$string['renewalnogateway'] = 'The renewal of this credential has a fee, but payment is not possible at the moment. Please contact the issuer.';
$string['renewalof'] = 'Renewal: {$a}';
$string['renewalpaid'] = 'The renewal is paid. You get the new credential as soon as everything else is done, such as courses or approval.';
$string['renewalpay'] = 'You can renew this credential now. The renewal costs {$a->cost}.';
$string['renewalpaycourses'] = 'You can renew this credential now. You have to complete the courses again, and the renewal costs {$a->cost}.';
$string['renewalsummary'] = 'Renewal: {$a} days before expiry';
$string['renewpin'] = 'New PIN';
$string['replacekeys'] = 'Replace keys';
$string['replacekeysintro'] = 'Replace the keys from time to time, for example once a year. Files signed with a replaced key stay valid. Withdraw a key only if someone else may have got hold of it: everything signed with it becomes invalid.';
$string['replacesecret'] = 'Replace secret';
$string['replacesecretconfirm'] = 'Replace the secret of "{$a}"? The other system will not accept anything until it has the new one.';
$string['reportproblem'] = 'The last file could not be sent:';
$string['request:approved'] = 'Your approval was recorded. The next stage has to approve now.';
$string['request:rejected'] = 'The request was rejected.';
$string['requested'] = 'The credential was requested. It will be issued once it is approved.';
$string['requestedon'] = 'Requested on';
$string['resetcourses'] = 'Reset courses for renewal';
$string['resetcourses_help'] = 'Moodle courses can be completed only once. If this is on, the results of the learner in all courses above are deleted when renewal begins, so that the courses can be completed again: attempts, submissions, grades and completion. This cannot be undone, and it also affects other templates that use the same courses.

Contributions to forums, glossaries, databases, wikis, workshops and chats stay, as do enrolments, groups and exceptions such as more time. If a credential of the learner is under legal hold, nothing is deleted.

This also applies to credentials that have been issued already, unless they expired more than 30 days ago.';
$string['resetsummary'] = 'Courses are reset for renewal';
$string['result'] = 'Result';
$string['retrydone'] = 'The messages will be sent again the next time cron runs.';
$string['retryfailed'] = 'Send failed messages again';
$string['review'] = 'Review';
$string['reviewexternal'] = 'Review an external credential';
$string['reviewintro'] = 'Open the file and compare it with the details below. If in doubt, ask the issuer. Your decision is recorded in the ledger with your user ID and cannot be changed.';
$string['reviewmessage'] = 'Message to the holder';
$string['reviewmessage_help'] = 'The holder sees this. If you reject the credential, say what is missing.';
$string['revoke'] = 'Revoke';
$string['revokecredential'] = 'Revoke credential';
$string['revoked'] = 'The credential was revoked.';
$string['revokedon'] = 'Revoked on';
$string['revokeintro'] = 'You are about to revoke "{$a->credential}" of {$a->recipient}. This cannot be undone.';
$string['rolemissing'] = 'Deleted role';
$string['row'] = 'Row';
$string['scan'] = 'Check a PDF file';
$string['scan:damaged'] = 'The file belongs to a credential whose record does not match the ledger. Nothing can be confirmed.';
$string['scan:extended'] = 'This is not the file that was issued. It was changed: something was added to the file of the credential below.';
$string['scan:issued'] = 'This is exactly the file that was issued. The current status of the credential is shown below.';
$string['scan:notissued'] = 'This file was not issued here, or it was changed. A scan, a printout or a file saved again by another program is never the same file: check it by its code instead.';
$string['scanactive'] = 'The file contains scripts, attachments or commands. Files issued here never do. Be careful when you open it.';
$string['scanhint'] = 'Choose the file or drop it on the field. No more than {$a}. It is only checked, not stored.';
$string['scaninstead'] = 'Check a PDF file instead';
$string['scanintro'] = 'Find out whether a PDF file is one that was issued here, and whether it was changed since.';
$string['scanresult'] = 'Result of the check';
$string['sdjwt'] = 'SD-JWT';
$string['sdjwt:download'] = 'Download SD-JWT';
$string['sdjwtreveal'] = 'Show these details in the file';
$string['secretshown'] = 'Saved. The secret of this connection is shown only now. Enter it in the other system: {$a}';
$string['selectrequest'] = 'Select the request for {$a}';
$string['sendagain'] = 'Send again';
$string['sendbackward'] = 'Send backward';
$string['sendtest'] = 'Send test message';
$string['sethold'] = 'Place legal hold';
$string['setholdintro'] = 'Under legal hold, the data of "{$a->credential}" of {$a->recipient} are not erased, not even after a privacy request, and no course of this person is reset for a renewal. An erasure asked for in the meantime is made up for when you end the legal hold.';
$string['settings'] = 'Settings';
$string['sharelink'] = 'Link to share';
$string['showname'] = 'Show the name';
$string['showname:everyone'] = 'To everyone who has the code';
$string['showname:pin'] = 'Only with the PIN of the recipient';
$string['showname_desc'] = 'Whether the verification page shows the name of the recipient. Without the name, nobody can tell whom a credential belongs to. With a PIN, recipients decide who sees it: they find the PIN on their page "My credentials".';
$string['showrecipient'] = 'Show the name';
$string['signature:broken'] = 'Not valid';
$string['signature:broken_desc'] = 'The signed part was changed, or the signature belongs to something else.';
$string['signature:unknown'] = 'Not checked';
$string['signature:unknown_desc'] = 'This kind of signature cannot be checked here.';
$string['signature:valid'] = 'Valid';
$string['signature:valid_desc'] = 'The signed part was not changed since it was signed.';
$string['signatureadded'] = 'Something was added to the file after this signature.';
$string['signatureowner:other'] = 'This certificate was not used by this site. Its name can be chosen freely and is not checked here.';
$string['signatureowner:site'] = 'This site has signed with this certificate.';
$string['signatures'] = 'Signatures in the file';
$string['signcertificates'] = 'Certificates of the program';
$string['signcertificates_desc'] = 'Full path of a file with the certificate that belongs to the key, followed by those of the authorities above (PEM).';
$string['signcommand'] = 'Program that signs';
$string['signcommand_desc'] = 'Full path of a program that reads data from its input and writes the signature to its output: SHA-256 with RSA (PKCS #1 v1.5) or with ECDSA (DER). It gets no arguments. The README has an example.';
$string['signedfiles'] = 'Signed files for wallets and verifiers';
$string['signedfilesintro'] = 'The signature proves that the content comes from the issuer and was not changed. Treat the files with care: whoever has one can show it.';
$string['siteitself'] = 'This site';
$string['skills'] = 'ESCO skills and occupations';
$string['skills_help'] = 'One in each line: the address (concept URI) from the ESCO portal, a space, and the name. For example:

http://data.europa.eu/esco/skill/0a1b2c3d-0000-0000-0000-000000000000 fire safety regulations

They are part of the credential and are shown on the public page. A change applies to new credentials only.';
$string['source'] = 'Requested through';
$string['source:completion'] = 'Course completion';
$string['source:csv'] = 'File';
$string['source:manual'] = 'By hand';
$string['source:payment'] = 'Paid renewal';
$string['source:webservice'] = 'Web service';
$string['stage'] = 'Stage';
$string['stageof'] = '{$a->stage} of {$a->count}: {$a->role}';
$string['status:accepted'] = 'Accepted';
$string['status:active'] = 'Valid';
$string['status:approved'] = 'Approved';
$string['status:cancelled'] = 'Cancelled';
$string['status:damaged'] = 'Record changed';
$string['status:delivered'] = 'Delivered';
$string['status:erased'] = 'Erased';
$string['status:expired'] = 'Expired';
$string['status:failed'] = 'Failed';
$string['status:grace'] = 'In grace period';
$string['status:pending'] = 'Waiting';
$string['status:refunded'] = 'Refunded';
$string['status:rejected'] = 'Not approved';
$string['status:renewed'] = 'Renewed';
$string['status:revoked'] = 'Revoked';
$string['status:sent'] = 'Sent';
$string['status:shipped'] = 'Shipped';
$string['status:surplus'] = 'Not needed, refund';
$string['task:check_ledger'] = 'Check the ledger and get a time stamp for it';
$string['task:process_lifecycle'] = 'Messages on expiry, and renewal of credentials';
$string['task:remind_approvers'] = 'Tell approvers and reviewers what waits for them';
$string['task:send_reports'] = 'Send files with new and changed credentials to regulators';
$string['task:send_webhooks'] = 'Send webhooks';
$string['task:watch_ledger'] = 'Look for unusual actions and problems';
$string['template'] = 'Template';
$string['templates'] = 'Credential templates';
$string['tenantcolor'] = 'Colour';
$string['tenantcolor_help'] = 'Shown as a bar on the verification page. For example #0f6cbf.';
$string['tenantid'] = 'Issuer';
$string['tenantid_help'] = 'In whose name the credentials are issued. If the tenant has a quota, each credential is deducted from it. A change applies to new credentials only.';
$string['tenantname'] = 'Name';
$string['tenantname_help'] = 'Shown as the issuer in credentials, PDF files, signed files and messages. Credentials already issued keep the old name.';
$string['tenants'] = 'Tenants';
$string['tenantsintro'] = 'Tenants are organisations in whose name this site issues credentials. Choose the tenant in a credential template. All staff of the credential ledger see the credentials of all tenants.';
$string['tenanturl'] = 'Website';
$string['tenanturl_help'] = 'Part of the credential as the address of the issuer. If this is empty, it is the address of this site.';
$string['testdone'] = 'The other system has accepted the test message.';
$string['testsignature'] = 'Test the signature';
$string['testsignaturedone'] = 'Key, certificate and time stamp work.';
$string['timestamp'] = 'Time stamp';
$string['timestampby'] = '{$a->time}, {$a->authority}';
$string['timestamps'] = 'Time stamps';
$string['timestamps_desc'] = 'An authority outside of the site confirms when a PDF file was signed, and what the ledger looked like on a day.';
$string['token'] = 'Token of the other system';
$string['token_help'] = 'If the other system has given you a token, it is sent in the header "Authorization: Bearer". It is stored encrypted and not shown again. If you leave this empty, a stored token stays as it is, unless the address changes to another server.';
$string['tokenlost'] = 'Changes saved. The stored token was removed, because the new address belongs to another server. Enter the token of that server if it needs one.';
$string['tracking'] = 'Tracking';
$string['tsapassword'] = 'Password at the time stamp authority';
$string['tsaurl'] = 'Time stamp authority';
$string['tsaurl_desc'] = 'Address of a service for time stamps as in RFC 3161. The time stamp proves that a file was signed before the certificate expired. The service gets only a hash. Leave this empty to sign without time stamps.';
$string['tsauser'] = 'User at the time stamp authority';
$string['tsauser_desc'] = 'Only if the authority asks for a name and password.';
$string['unarchive'] = 'Take back into use';
$string['usedefault'] = 'Start again with the default design';
$string['validity'] = 'Valid for';
$string['validitydays'] = 'Valid for (days)';
$string['validitydays_help'] = 'Number of days after which a credential expires. 0 means that it never expires. Changes apply to new credentials only.';
$string['value'] = 'Value in the file';
$string['vault'] = 'External credentials';
$string['verify'] = 'Verify a credential';
$string['verifyinstead'] = 'Check a credential by its code instead';
$string['version'] = 'Version';
$string['waitingcount'] = 'Waiting: {$a}';
$string['wallet:achievement'] = 'Achievement';
$string['wallet:apple'] = 'Apple Wallet';
$string['wallet:appleadd'] = 'Add to Apple Wallet';
$string['wallet:appleintro'] = 'For iPhone and Apple Watch. Open this page on the iPhone, or send the file to it.';
$string['wallet:digital'] = 'Digital identity wallet';
$string['wallet:digitalintro'] = 'For wallets that support OpenID, such as those of the European Union. You decide each time whether to show your name.';
$string['wallet:google'] = 'Google Wallet';
$string['wallet:googleadd'] = 'Add to Google Wallet';
$string['wallet:googleintro'] = 'For Android. This sends your name and the details of the credential to Google.';
$string['wallet:issuer_name'] = 'Issuer';
$string['wallet:recipientid'] = 'User ID';
$string['wallet:recipientname'] = 'Full name';
$string['wallet:type'] = 'Training credential';
$string['walletaddresses'] = 'Wallets look at these two addresses first. The web server has to lead them to this plugin; the README says how.';
$string['walletintro'] = 'A wallet has a copy of the credential. If the credential is revoked or renewed later, a pass in Apple Wallet or Google Wallet does not change. The code on it always shows the current status.';
$string['walletkeymissing'] = 'There is no key for digital identity wallets and smartcards yet. Choose "Replace keys" to create one. Files signed before stay valid.';
$string['walletnewoffer'] = 'Make a new code';
$string['walletoffer'] = 'Scan this code with your wallet and enter the PIN there. Both work once and for {$a} minutes. Do not show them to anyone.';
$string['walletoffercreate'] = 'Show the code';
$string['walletopen'] = 'Open the wallet on this device';
$string['walletproblem'] = 'Passes cannot be made.';
$string['walletqr'] = 'QR code for your wallet';
$string['wallets'] = 'Wallets';
$string['wallets_desc'] = 'Learners can add valid credentials to a wallet on their phone. "Signing keys" shows whether files and certificates work.';
$string['walletsnone'] = 'Learners cannot add credentials to wallets. An administrator can change this in the settings.';
$string['wallettest'] = 'Test the addresses';
$string['wallettestdone'] = 'Both addresses work.';
$string['wallettestfailed'] = 'This address does not lead to the plugin: {$a}. If it works in your browser, the server may not be allowed to open it or may not trust its certificate; see "HTTP security" in the site administration and curl.cainfo in php.ini.';
$string['way'] = 'Way';
$string['way:print'] = 'Print service';
$string['way:program'] = 'Files with the program from the settings';
$string['way:upload'] = 'Files by https';
$string['way:webhook'] = 'Webhook';
$string['way_help'] = '* Webhook: a message (JSON) for each credential that is issued, revoked or erased or expires. It is sent the next time cron runs and tried again for three days.
* Files: once a day, a CSV file with all credentials that were issued, revoked or erased since the last one.
* Print service: orders for printed copies (JSON with the print file and the postal address). They are sent the next time cron runs.

This cannot be changed later.';
$string['weasyprintpath'] = 'Path to WeasyPrint';
$string['weasyprintpath_desc'] = 'Full path of the command weasyprint on the server.';
$string['width'] = 'Width (mm)';
$string['withdrawkey'] = 'Withdraw';
$string['withdrawkeyconfirm'] = 'Withdraw the key "{$a}"? Every file signed with it becomes invalid, and learners have to download theirs again. This cannot be undone.';
$string['x'] = 'From left (mm)';
$string['y'] = 'From top (mm)';
$string['yearstart'] = 'Credits: first month of the year';
$string['yearstart_desc'] = 'For professional bodies whose year does not start in January. Changing this also changes the accounts of earlier years.';
$string['yourdecision'] = 'Your decision';
