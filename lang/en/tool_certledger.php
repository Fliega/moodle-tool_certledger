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

$string['addbox'] = 'Box or frame';
$string['addelement'] = 'Add';
$string['addimage'] = 'Image';
$string['addqr'] = 'QR code';
$string['addtext'] = 'Text';
$string['algorithm'] = 'Algorithm';
$string['align'] = 'Alignment';
$string['align:center'] = 'Centre';
$string['align:left'] = 'Left';
$string['align:right'] = 'Right';
$string['archive'] = 'Archive';
$string['archived'] = 'Archived';
$string['backgroundcolor'] = 'Background colour';
$string['backgroundimage'] = 'Background image';
$string['badtimestamp'] = 'There is a time stamp, but it is not valid.';
$string['bold'] = 'Bold';
$string['bringforward'] = 'Bring forward';
$string['canvas'] = 'Page. Use the arrow keys to move the selected element by 1 mm, or by 0.1 mm with Shift.';
$string['certificateexpiring'] = 'The certificate has expired or expires within 30 days. Without a valid certificate, no new PDF files are made.';
$string['certificateissuer'] = 'Certificate issued by';
$string['certificateof'] = 'Certificate of';
$string['certificateuntil'] = 'Certificate valid until';
$string['certledger:issue'] = 'Issue credentials';
$string['certledger:managekeys'] = 'Manage signing keys';
$string['certledger:managetemplates'] = 'Manage credential templates';
$string['certledger:revoke'] = 'Revoke credentials';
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
$string['code'] = 'Verification code';
$string['color'] = 'Colour';
$string['copylink'] = 'Copy link';
$string['coursemissing'] = 'Course deleted';
$string['courses'] = 'Courses to complete';
$string['courses_help'] = 'Whoever completes all of these courses gets the credential automatically, usually within a few minutes. Leave this empty to issue it only by hand, from a file or by web service.

The rule is checked each time someone completes one of the courses. People who had already completed all of them before you set it up get nothing; use a file for them. Nobody gets a second credential while the first one is valid.';
$string['createkeys'] = 'Create keys';
$string['credential'] = 'Credential';
$string['csvdelimiter'] = 'Separator';
$string['csvhint'] = 'The first line names the columns. One of them has to be {$a->columns}; other columns are ignored. No more than {$a->max} people in one file.';
$string['damaged'] = 'The record of this credential does not match the ledger. It may have been changed. Please contact the issuer.';
$string['default:awardedto'] = 'This certifies that';
$string['default:for'] = 'has successfully completed';
$string['default:title'] = 'Certificate';
$string['description'] = 'Description';
$string['description_help'] = 'What the holder has shown or learned. Shown on the verification page.';
$string['design'] = 'Design';
$string['designintro'] = 'Move elements with the mouse or change the numbers. The preview shows the real PDF file. Credentials already issued keep their design.';
$string['designof'] = 'Design of "{$a}"';
$string['downloadpdf'] = 'Download PDF';
$string['duplicate'] = 'Duplicate';
$string['edittemplate'] = 'Edit template';
$string['elements'] = 'Elements, from back to front';
$string['encoding'] = 'Encoding';
$string['erased'] = 'Erased';
$string['error:alreadyissued'] = 'This user already has a valid credential from this template.';
$string['error:alreadyrevoked'] = 'This credential is already revoked.';
$string['error:archived'] = 'This template is archived.';
$string['error:busy'] = 'The ledger is busy. Please try again.';
$string['error:ceucredits'] = 'Enter a number from 0 to 9999.';
$string['error:csvcolumn'] = 'The first line of the file has to contain one of these columns: {$a}.';
$string['error:csvduplicate'] = 'Same person as in row {$a}.';
$string['error:csvgone'] = 'The file is no longer available. Please upload it again.';
$string['error:csvrows'] = 'The file has too many rows. The limit is {$a}; split the file.';
$string['error:design'] = 'The design cannot be read. Reload the page and try again.';
$string['error:designchanged'] = 'The stored design of this credential was changed. No document can be made from it.';
$string['error:designimage'] = 'The design uses the image "{$a}", which is not among the images.';
$string['error:designtext'] = 'A text is too long. The limit is {$a} characters.';
$string['error:documentchanged'] = 'The stored PDF file is missing or does not match the ledger. Please contact the issuer.';
$string['error:image'] = '"{$a}" is not a PNG or JPEG image.';
$string['error:key'] = 'The signing key could not be created or used. Check the OpenSSL extension of PHP.';
$string['error:keywithdrawn'] = 'This key is already withdrawn.';
$string['error:nodocument'] = 'There is no PDF file for this credential.';
$string['error:noexport'] = 'There is no signed file for this credential.';
$string['error:nofile'] = 'Choose a file.';
$string['error:nokey'] = 'The site has no signing key in use. Please contact the administrator.';
$string['error:notpdf'] = 'This is not a PDF file.';
$string['error:renderer'] = 'The PDF file could not be made. Please try again later or contact the administrator.';
$string['error:signature'] = 'The PDF file could not be signed. Please try again later or contact the administrator.';
$string['error:toolarge'] = 'The file is too large. The limit is {$a}.';
$string['error:upload'] = 'The file did not arrive. Please try again.';
$string['error:user'] = 'Choose an active user.';
$string['error:userambiguous'] = 'More than one user matches.';
$string['error:userinactive'] = 'This user account is not active.';
$string['error:usernotfound'] = 'No user matches.';
$string['error:validitydays'] = 'Enter a number from 0 to 36500.';
$string['event:credential_issued'] = 'Credential issued';
$string['event:credential_revoked'] = 'Credential revoked';
$string['event:document_created'] = 'Credential PDF created';
$string['event:signing_key_created'] = 'Signing key created';
$string['event:signing_key_withdrawn'] = 'Signing key withdrawn';
$string['event:template_created'] = 'Credential template created';
$string['event:template_updated'] = 'Credential template updated';
$string['expireson'] = 'Expires on';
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
$string['height'] = 'Height (mm)';
$string['images'] = 'Images';
$string['images_help'] = 'PNG or JPEG files for logos, signatures and backgrounds. Save the design after adding files; then they can be chosen in the studio.';
$string['import'] = 'Issue from a file';
$string['importconfirm'] = 'Issue now';
$string['importdone'] = 'Credentials issued from "{$a->template}": {$a->count}';
$string['importmore'] = 'And {$a} more.';
$string['importpreview'] = 'Credentials to be issued from "{$a->template}": {$a->count}. Nothing has been issued yet.';
$string['importproblems'] = 'Rows that are left out: {$a}';
$string['issuecredential'] = 'Issue credential';
$string['issued'] = 'The credential was issued.';
$string['issuedon'] = 'Issued on';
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
$string['ledger'] = 'Issued credentials';
$string['line'] = 'Line width (mm)';
$string['linkcopied'] = 'Link copied';
$string['linkedin'] = 'LinkedIn';
$string['linkedin_desc'] = 'People get a link to add a valid credential to their LinkedIn profile. Name, dates and verification code are sent to LinkedIn when they open it. Needs public verification.';
$string['linkedinadd'] = 'Add to LinkedIn';
$string['message:issued'] = 'You have received the credential "{$a->credential}" from {$a->issuer}.

See and share your credentials: {$a->url}';
$string['message:issuedsubject'] = 'New credential: {$a->credential}';
$string['message:revoked'] = 'Your credential "{$a->credential}" from {$a->issuer} was revoked.

Reason: {$a->reason}

Your credentials: {$a->url}';
$string['message:revokedsubject'] = 'Credential revoked: {$a->credential}';
$string['messageprovider:credentialissued'] = 'You received a credential';
$string['messageprovider:credentialrevoked'] = 'One of your credentials was revoked';
$string['mycredentials'] = 'My credentials';
$string['newtemplate'] = 'New template';
$string['nocredentials'] = 'You have no credentials yet.';
$string['noimage'] = 'None';
$string['noissues'] = 'No credentials have been issued yet.';
$string['nosignature'] = 'The file has no signature.';
$string['note'] = 'Internal note';
$string['note_help'] = 'Not shown to the public. It is part of the data the recipient gets with a privacy export.';
$string['notemplates'] = 'There are no templates in use yet.';
$string['notfound'] = 'There is no credential with this code. Check that you entered all 32 characters.';
$string['openbadge'] = 'Open Badge 3.0';
$string['openbadge:json'] = 'Download Open Badge (JSON)';
$string['openbadge:jwt'] = 'Download Open Badge (JWT)';
$string['openbadgeintro'] = 'For badge collections and most verifiers. It contains your name. If a service does not take one of the files, try the other.';
$string['opensinnewwindow'] = 'opens in a new window';
$string['p12file'] = 'Path to the .p12 file';
$string['p12file_desc'] = 'Full path on the server of the file with key, certificate and the certificates of the authorities above (PKCS #12, .p12 or .pfx). Keep it outside of the web folder; the web server and cron have to be able to read it.';
$string['p12password'] = 'Password of the .p12 file';
$string['p12password_desc'] = 'Stored encrypted.';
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
$string['pin'] = 'PIN';
$string['pinhint'] = 'You get the PIN from the person the credential belongs to.';
$string['pinpaused'] = 'Too many wrong attempts. Please try again in {$a} minutes.';
$string['pinrenewed'] = 'You have a new PIN. The old one no longer works.';
$string['pinshare'] = 'Your name is shown only to people who also enter this PIN. Give it to those who may see your name.';
$string['pinwrong'] = 'The PIN is wrong.';
$string['pluginname'] = 'Credential ledger';
$string['preview'] = 'Preview PDF';
$string['previewprint'] = 'Preview with crop marks';
$string['printfile'] = 'Print file';
$string['privacy:actions'] = 'Actions in the ledger';
$string['privacy:metadata:core_files'] = 'The PDF file of a credential contains the name of the recipient. It is deleted on erasure.';
$string['privacy:metadata:linkedin'] = 'LinkedIn receives data only when the recipient opens the link to add a credential to their profile.';
$string['privacy:metadata:linkedin:code'] = 'Verification code and address of the public page';
$string['privacy:metadata:linkedin:credential'] = 'Name, issuer and dates of the credential';
$string['privacy:metadata:timestamp'] = 'If a time stamp authority is set up, it confirms when a PDF file was signed.';
$string['privacy:metadata:timestamp:hash'] = 'A hash of the signature. It does not say anything about the recipient.';
$string['privacy:metadata:tool_certledger_claims'] = 'Personal details of a credential. They are deleted on erasure.';
$string['privacy:metadata:tool_certledger_claims:disclosure'] = 'The detail itself, such as the name of the recipient';
$string['privacy:metadata:tool_certledger_claims:name'] = 'Kind of detail';
$string['privacy:metadata:tool_certledger_issues'] = 'Issued credentials';
$string['privacy:metadata:tool_certledger_issues:code'] = 'Verification code';
$string['privacy:metadata:tool_certledger_issues:filehash'] = 'SHA-256 of the PDF file';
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
$string['problem'] = 'Problem';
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
$string['recipientid'] = 'User ID on this site';
$string['renderer'] = 'PDF made by';
$string['renderer:builtin'] = 'Moodle (TCPDF)';
$string['renderer:chromium'] = 'Chromium';
$string['renderer:weasyprint'] = 'WeasyPrint';
$string['renderer_desc'] = 'The built-in way needs nothing else and is enough for most languages. Chromium and WeasyPrint use the fonts installed on the server, for example for Chinese, Japanese or Korean. If the program fails, cron tries again later. Files that exist already do not change.';
$string['renewpin'] = 'New PIN';
$string['replacekeys'] = 'Replace keys';
$string['replacekeysintro'] = 'Replace the keys from time to time, for example once a year. Files signed with a replaced key stay valid. Withdraw a key only if someone else may have got hold of it: everything signed with it becomes invalid.';
$string['result'] = 'Result';
$string['revoke'] = 'Revoke';
$string['revokecredential'] = 'Revoke credential';
$string['revoked'] = 'The credential was revoked.';
$string['revokedon'] = 'Revoked on';
$string['revokeintro'] = 'You are about to revoke "{$a->credential}" of {$a->recipient}. This cannot be undone.';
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
$string['sendbackward'] = 'Send backward';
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
$string['status:active'] = 'Valid';
$string['status:damaged'] = 'Record changed';
$string['status:expired'] = 'Expired';
$string['status:revoked'] = 'Revoked';
$string['template'] = 'Template';
$string['templates'] = 'Credential templates';
$string['testsignature'] = 'Test the signature';
$string['testsignaturedone'] = 'Key, certificate and time stamp work.';
$string['timestamp'] = 'Time stamp';
$string['timestampby'] = '{$a->time}, {$a->authority}';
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
$string['verify'] = 'Verify a credential';
$string['verifyinstead'] = 'Check a credential by its code instead';
$string['version'] = 'Version';
$string['weasyprintpath'] = 'Path to WeasyPrint';
$string['weasyprintpath_desc'] = 'Full path of the command weasyprint on the server.';
$string['width'] = 'Width (mm)';
$string['withdrawkey'] = 'Withdraw';
$string['withdrawkeyconfirm'] = 'Withdraw the key "{$a}"? Every file signed with it becomes invalid, and learners have to download theirs again. This cannot be undone.';
$string['x'] = 'From left (mm)';
$string['y'] = 'From top (mm)';
