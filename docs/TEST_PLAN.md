# Test plan

Tester: ______  Date: ______  Version: ______  Browser: ______  Site: ______

Tick the boxes in your own copy. "Auto" names the automatic test that covers the case as well.

## Setup

- Moodle 4.5 to 5.3 with PostgreSQL or MariaDB and working cron. Debugging level DEVELOPER, as the script below needs it.
- A mail catcher such as Mailpit as the SMTP server, so that no message leaves the site.
- For signed PDF files: a test certificate as a `.p12` file with password, and `openssl` on the command line.
- For the binder: Python 3.8 or later.
- The activity `mod_certledger` is not needed.

From the Moodle root (in Moodle 5.1 and later, the path starts with `public/admin`):

```bash
php admin/tool/certledger/tests/real/seed.php --password=CHOOSE --csv=/tmp/import.csv
php admin/cli/cron.php
```

The script needs a fresh site. `--learners=12` makes a small one.

## Test data

| What | Name | For |
|---|---|---|
| Learners | `cl0001` to `cl0300` | in both courses; only the first ten get emails |
| Names that cause trouble | `cl0001` `<b>Ann</b> O'Brien`, `cl0002` Zoë Müller-Łukasiewicz, `cl0003` `=SUM(1+1)`, `cl0004` 170 letters, `cl0005` 山田 太郎 | escaping, spreadsheets, PDF |
| Staff | `clteacher` (teacher in both courses), `clmanager` (site manager), `cloutsider` (no course) | roles |
| Courses | CLFIRE, completed by all; CLLAB, completed by every second learner | rules |
| Template Fire safety | 365 days, 30 days of grace, renewal 60 days before expiry, courses are reset | expiry and renewal |
| Template Laboratory A & B | issued by the tenant "Academy A & B" with a quota of 300, needs both courses | tenants, escaping |
| Template Crane operator | approval by a teacher, then a manager | approvals |
| Template Import from a file | no courses, never expires | CSV |
| Special credentials | `cl0006` revoked, `cl0007` under legal hold | states |
| File `import.csv` | 300 learners, `cl0001` a second time, the unknown `nobody` and an empty row | import |

Result with 300 learners: 450 credentials, 150 requests, 603 entries in the ledger, no problems.

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite tool_certledger_testsuite` | no failures; one test is skipped without Python 3 |
| One test | `vendor/bin/phpunit --filter test_missing_on_disk admin/tool/certledger/tests/local/document_test.php` | OK |
| Browser | `php admin/tool/behat/cli/run.php --tags=@tool_certledger` | all scenarios pass; run them without plugins that show a floating button, such as ReadAssist, which covers buttons in the test browser |
| JavaScript | `node --test 'tests/js/*.test.mjs'` | all tests pass; they cover the editor for certificates |
| Code | `moodle-plugin-ci phpcs --max-warnings 0`, also `phplint`, `phpmd`, `phpdoc`, `validate`, `savepoints`, `mustache`, `grunt` | no error, no warning |

The JavaScript tests run in the folder of the plugin. They need Node 22.15 or newer and no Moodle site. All others run from the
Moodle root.

## Short round

- [ ] TP-01 As `clmanager`, open *Credential ledger*. 450 credentials on nine pages, newest first.
- [ ] TP-02 Issue "Import from a file" to `cl0020`. The page of the public check opens and says *Valid*.
- [ ] TP-03 Issue the same again. It is refused: the person has a valid credential already.
- [ ] TP-04 As `cl0020`, open *My credentials* on the profile, download the PDF file and open it.
- [ ] TP-05 Open the address under *Link to share* in a private window. *Valid*, with name, issuer and date.
- [ ] TP-06 Change one character of the code in the address. "There is no credential with this code."
- [ ] TP-07 As `clmanager`, revoke the credential. The private window now says *Revoked* with the reason, not the note.
- [ ] TP-08 In *Check a PDF file*, choose the file from TP-04. It is the file that was issued, and it is revoked.
- [ ] TP-09 As `clteacher`, open the requests, approve one. As `clmanager`, approve it too. The learner gets the credential.
- [ ] TP-10 As `cl0020`, open the address of *Credential ledger*. Refused.
- [ ] TP-11 `php admin/tool/certledger/cli/verify_ledger.php` ends with `Problems: 0` and exit code 0.

## Issuing

- [ ] TP-20 Double click on *Issue*. One credential, not two.
- [ ] TP-21 Import `import.csv` for "Import from a file". The preview names the rows with mistakes. Issue: everybody who has no
  credential yet gets one. Reload the page: nothing is issued twice. (Auto: `csv_importer_test`)
- [ ] TP-22 Import a file with the column `email` and one address in capital letters. The person is found.
- [ ] TP-23 Complete CLLAB for `cl0021` and run cron. "Laboratory A & B" is issued, and a request for "Crane operator" waits.
  (Auto: `completion_rule_test`)
- [ ] TP-24 Run only the task that issues, not the whole cron: `php admin/cli/adhoc_task.php --execute
  --classname='\tool_certledger\task\issue_on_completion'`. The same result, no error. (Auto: `completion_rule_test::test_grades`)
- [ ] TP-25 In a template, enter `99999999999` days. Refused with "0 to 36500".
- [ ] TP-26 Description `Score <50 % & p<0.05, so "not passed"`. It appears in full in the form, on the public page and in the
  PDF file. (Auto: `text_test`)
- [ ] TP-27 Archive a template. It cannot be chosen any more, its credentials stay valid.
- [ ] TP-28 Hide CLLAB, then open an activity *Credential* with "Laboratory A & B" as a learner without this credential. The list says
  "A course that you cannot see at the moment", without name and link. A teacher of CLLAB sees the name.
  (Auto: `api_test::test_hidden_course`)
- [ ] TP-29 As `cl0022`, add an external credential with the name `Lifting <5 t`, the issuer `A & B` and the number `K <17`. The three
  texts are complete on *My credentials* and in the review. A name of three spaces is refused. (Auto: `external_form_test`)

## Approvals

- [ ] TP-30 As `clteacher`, approve 50 requests at once. They move to the manager. (Auto: `approval.feature`)
- [ ] TP-31 Refuse one without a reason: not possible. With a reason: the learner gets a message without the reason.
- [ ] TP-32 Two people open the same request and both press *Approve*. One approval is stored, and the second person sees the
  request as it is now.
- [ ] TP-33 `cloutsider` opens the address of a request. Refused.
- [ ] TP-34 Set a course of the template to separate groups. A non-editing teacher in one group sees and approves only requests
  of learners in this group, also in the number of the daily message. A teacher without a group sees none, and the address of
  another request is refused. An editing teacher sees all. (Auto: `approvers_test`)
- [ ] TP-35 As `clmanager`, open the request of a learner without a group in this course. It says that nobody can approve the
  stage. Put the learner into the group of the teacher: the note is gone, and the teacher finds the request. Suspend the teacher, or
  set the login method *No login*: the note is back, and the daily task sends this account nothing. (Auto: `approvers_test`)
- [ ] TP-36 Put a teacher and a learner only into a group that has *Group membership can be used in activities* (participation)
  switched off, in a course with separate groups. The teacher does not find the request of the learner.
  (Auto: `groups.feature`, `approvers_test::test_messaging_group`)
- [ ] TP-37 Open the same request in two tabs and approve in both. The second tab shows the request as approved, without buttons.
  (Auto: `groups.feature`)

## Revocation, legal hold, renewal

- [ ] TP-40 Revoke with the note `Case <3 & "open"`. The note is complete in the ledger, and absent from the public page.
- [ ] TP-41 Place a legal hold with a note, then try to erase the person. The credential stays until the hold ends.
  (Auto: `hold_test`)
- [ ] TP-42 Move the clock of a test system forward by 306 days and run cron. Holders of "Fire safety" get one message. The
  next ones follow 30 and 7 days before the expiry, none twice. (Auto: `notices_test`)
- [ ] TP-43 On day 306, the course is reset for the learner, except under legal hold. After a new completion, a second
  credential follows the first. (Auto: `renewal_test`)
- [ ] TP-44 On day 370 the public page says that the credential is in its grace period, on day 400 *Expired*.

## Public addresses

Without login, in a private window.

- [ ] TP-50 `verify.php` with an empty code, 5000 letters, `' OR 1=1` and `<script>`. The plain message, no error.
- [ ] TP-51 `status.php` and `issuer.php` contain no name, no email address and no number of a user.
- [ ] TP-52 Turn *Public verification* off. `verify.php` and `scan.php` ask for a login. `clmanager` can still check, and the
  learner no longer sees a link to share.
- [ ] TP-53 *Show the name* only with a PIN. No name on the page. With the PIN from *My credentials* the name appears, and the
  PIN is not in the address. After five wrong ones: "Please try again in 15 minutes", also for the right PIN. (Auto:
  `pin_test`)
- [ ] TP-54 `cl0021` opens the address of the PDF file of `cl0020`. Refused.

## Documents and signatures

- [ ] TP-60 Change the design, save, issue. The new file has the new design, an old one is unchanged. (Auto: `design.feature`)
- [ ] TP-61 PDF files for `cl0004` and `cl0005`. The long name is smaller, not cut. The Japanese name needs Chromium or
  WeasyPrint. Arabic, Hebrew, Thai and Cyrillic names work with TCPDF. Tamil and emoji do not.
- [ ] TP-62 Set up the certificate, download a new file. *Check a PDF file* and a PDF reader show the signature.
- [ ] TP-63 Change one byte in the file and check it. It is reported as changed. (Auto: `scan.feature`)
- [ ] TP-64 Let the time stamp authority hang (`nc -l 9444`). The download ends after about 20 seconds with "could not be
  signed. Please try again later". Other people can go on issuing. When the authority answers again, the download works.
- [ ] TP-65 Create signing keys, download an Open Badge and an SD-JWT, and check them with a tool of your choice.
- [ ] TP-66 Replace the keys. Files signed with the old key remain valid. Withdraw a key: its files become invalid.
- [ ] TP-67 In the editor for certificates, select the frame around the page and choose *Duplicate*. The copy is as large as the
  frame. Add 20 copies of the QR code: all stay on the page, and the design can be saved. (Auto: `studio.test.mjs`)
- [ ] TP-68 On a touch screen, drag a text with one finger and touch another element with a second one. Only the text moves. With a
  mouse, open the context menu on an element, close it and move the mouse. Nothing moves. (Auto: `studio.test.mjs`)

## Tenants, credits, connections

- [ ] TP-70 Address `javascript:alert(1)` or colour `red;x` for a tenant. Refused.
- [ ] TP-71 Set the quota to the number already used and issue. Refused, and an alert appears. (Auto: `tenants.feature`)
- [ ] TP-72 *Credits by year*: the lists for issuer and credential show "Academy A & B" and "Laboratory A & B", not `&amp;`.
  (Auto: `account_test::test_filter_names`)
- [ ] TP-73 Download the credits and open them in a spreadsheet. `=SUM(1+1)` is a text, not a formula.
- [ ] TP-74 Webhook to a server that answers, one that answers 503, and one that never answers. The first gets the message. The
  others stay as *Waiting* with a reason and are tried again. (Auto: `outbox_test`)
- [ ] TP-75 Let the print service report a tracking code and a problem with a less-than sign, such as `Weight <20 g`. Both are complete
  in the list of orders. (Auto: `update_print_order_test`)
- [ ] TP-76 Leave an order for a print service that is switched off waiting for 91 days on a test system, and run the daily cleaning. The
  order is cancelled and its postal address is gone. (Auto: `print_orders_test::test_clean`)

## Integrity of the ledger

Work on a copy of the database. After each step run `verify_ledger.php`; it has to name the entry and end with exit code 1.

- [ ] TP-80 Change `timeexpires` of a credential in the database. Its public page says that the record does not match.
- [ ] TP-81 Set the status of a revoked credential back.
- [ ] TP-82 Give a credential to another user.
- [ ] TP-83 Change the actor of an entry in the ledger.
- [ ] TP-84 Delete a credential.
- [ ] TP-85 Delete the file of a PDF from `filedir`. The check reports the document and goes on with all others. The holder is
  told that the document cannot be delivered. (Auto: `document_test::test_missing_on_disk`)
- [ ] TP-86 Let the nightly task find one of these. Managers and administrators get a message and see an alert.
- [ ] TP-87 Ask for a binder, unpack it and run `python3 check_binder.py`. Intact. Change a file in it: it is named.

## Privacy

- [ ] TP-90 Export the data of `cl0020`: credentials, files, external credentials; nothing of others.
- [ ] TP-91 Erase `cl0020`. The public page of the credential still works, without a name. The ledger has no problems.

## Web services

- [ ] TP-95 With a token of `clmanager`: `issue_credential` for a template with courses returns id, code and address. An unknown
  person, template or field gives an error, not a credential.
- [ ] TP-96 With a token of `clteacher` or a learner: refused.
- [ ] TP-97 20 calls at the same time, 8 of them for the same person. One credential for this person, no gap in the ledger.
- [ ] TP-98 Change the path in the address of a connection with a token: the token stays. Change the host or the port: a message says
  that the token was removed, and the next delivery has no `Authorization` header. (Auto: `connections_test`)
- [ ] TP-99 A token of a manager without the right to configure the site can use all web services of its role. The settings of the
  plugin stay closed. (Auto: `settings_test::test_one_capability`)

## Failures

- [ ] TP-100 Open *Revoke*, log out in another tab, then send the form. Login page, the credential is still valid. After the login, the
  form for the same credential is open again. The same for *Place legal hold*, a request, a review, a print order, a design, a
  tenant, its quota, a connection, and *Edit template*, which must not become a new template. (Auto: `access.feature`)
- [ ] TP-101 Send a form with a wrong `sesskey`. Refused, nothing changes.
- [ ] TP-102 Upgrade from the last published version with credentials in place. Every old address, QR code, PDF file and signed
  file gives the same answer as before, and the ledger has no problems.
- [ ] TP-103 Stop the task that issues for completed courses, or the one that erases people, in the middle and run it again. Nobody
  gets a second credential or message, and the erasure is complete. (Auto: `interrupted_test`)

- [ ] TP-104 Use a self-signed certificate for the domain of a tenant. Saving is refused, and the message names the certificate as a
  possible reason. *Test the addresses* for wallets on a site with such a certificate fails too, and *Send test message* to such a
  server says "SSL certificate problem". Name the certificate in `curl.cainfo` and restart PHP: all three work.
  (Auto: `certificate_test`)

## Real test

The largest day of the plugin: a whole company gets its certificates. Fresh site, 300 learners, all plugins of the site
installed that will be there in production.

1. Run the script and note the time of the course rules.
2. Run cron and note the time for the PDF files and messages.
3. Import the CSV file.
4. Go through the short round as each role with 390, 768, 1366 and 1920 pixels, light and dark, with the console open.
5. Tamper as in TP-80 to TP-85, each on a fresh copy.
6. Export a binder with everything.
7. Look at the PHP log. It has to be free of messages of the plugin.

| Measured, version 1.0.4, 26 December 2026 | Figure | Limit |
|---|---|---|
| 300 people, 450 credentials and 150 requests by course rules | 10 s | 60 s |
| 450 PDF files by cron | 49 s | 3 min |
| 451 messages | 5 s | 60 s |
| CSV file with 302 rows: preview, then issue | 1.7 s, 2.6 s | 10 s each |
| 50 approvals at once | 2.5 s | 10 s |
| List of credentials, 50 rows of 850 | 133 reads, 0.5 s | 200 reads, 2 s |
| Requests, all 150 | 279 reads, 0.5 s | 2 s |
| *My credentials* with 12 and with 300 people on the site | 44 and 52 reads | no growth with the number of people |
| Public check | 20 reads, 0.2 s | 1 s |
| Check of a ledger with 1674 entries | 1.5 s | 10 s |
| 294 courses reset for renewal | 3 s | 60 s |
| Binder with 851 credentials and 449 PDF files | 15 s, 64 MB | 2 min |

Moodle 5.3.2, PHP 8.3, PostgreSQL 18, everything on one computer.

## Tracing a bug

- *Alerts* and `cli/verify_ledger.php` name the credential or entry. The number is in the address of the pages.
- *Connections > Details* lists every message with the answer of the other server.
- Tables: `tool_certledger_issues` (credentials), `tool_certledger_log` (entries of the ledger), `tool_certledger_requests`.
- Documents, messages and connections run as tasks: *Site administration > Server > Tasks > Ad hoc tasks*.
- "The document has changed or is missing" means that a file in `filedir` is gone or different. Look at the last restore of
  the server first.
- A report needs: version, Moodle version, database, PDF renderer, the steps, and the output of `verify_ledger.php`. Never
  send keys, certificates or the file of a real person.
