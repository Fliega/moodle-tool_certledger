# Changelog

## 1.0.7 (2027-01-01)

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.6 (2027-01-01)

- The checks of the domain of a tenant and of the addresses for wallets accepted any certificate, although browsers and wallets refuse one
  they do not trust. They now fail in this case, and the message names the certificate as a possible reason. Sites with a certificate
  authority of their own have to make it known to PHP with `curl.cainfo`. Domains that are already in use are not checked again.

## 1.0.5 (2027-01-01)

- After a long break, sending a form led to "A required parameter (id) was missing" once people had logged in again. This happened when
  revoking, placing a legal hold, approving, reviewing and ordering a print. Instead of the template to be changed, an empty form for a
  new one was open. People now get back to the form they had open. What they had typed has to be entered again.
- In courses with separate groups, only groups that can be used in activities count for approvals. A teacher who shared nothing but a
  group for messages with a learner could see and approve the requests of this learner.
- Learners no longer read the names of hidden courses in the list of courses for a credential. The list says that there is a course they
  cannot see at the moment.
- The postal address of a print order that could never be sent was kept for ever. Such orders are now cancelled after 90 days and the
  address is deleted, as for all others. Old ones are cleaned up by the next daily task.
- Name, issuer and number of an external credential, and the names of skills in a template, are stored in full. Everything after a `<`
  was lost. A name of nothing but spaces is refused.
- Print services can report a tracking code or a problem with a less-than sign. The report was refused.
- The export of personal data shows the problem of a print order only if the order has failed.
- Editor for certificates: a copy is as large as its original, and copies of copies stay on the page. A second finger no longer takes over
  the element that is being dragged, and the right mouse button no longer starts to move it.

## 1.0.4 (2026-12-27)

- Texts with a less-than sign are stored in full. In the notes on revocations, legal holds, approvals and print orders, in the message
  to the holder of an external credential and in the description of a template, everything after a `<` was lost without a warning:
  "Score <50 %" became "Score". Texts that were cut before cannot be recovered. Please look through your descriptions and notes.
- Credentials for completing a course are issued as well when the web service is used or the task runs on its own. Both ended with an
  error if the course had not been opened by another part of Moodle in the same run.
- If the file of a credential or of an external certificate is missing on the server, the check of the ledger reports it and goes on.
  Until now the check stopped with an error, so that later problems stayed unknown.
- The lists on the page *Credits by year* show names such as "Laboratory A & B" as they are.
- Security: in a course with separate groups, a role in this course lets people approve, see and count only requests of members of their
  own groups. Non-editing teachers saw and approved the requests of all groups. People without a group now have nothing to approve there.
  Roles for the whole site or a category and the right to access all groups work as before. If nobody can approve a stage, for example
  because a learner is in no group, the request keeps waiting as before, and its page now says so. Look through *All requests* after the
  update if you use separate groups. Accounts that are deleted, suspended or have the login method *No login* do not count as people
  who can approve.
- Security: when the address of a connection changes to another server, the stored token is removed, unless a new one is entered. It was
  sent to the new server. A message says so.
- Credentials, codes, files and the ledger do not change with this version.

## 1.0.3

- Messages about signatures, wallets, connections and the check of the ledger come from the language file and can be translated.

## 1.0.2

- Signed files (Open Badge, SD-JWT) and passes for Apple Wallet can be downloaded again. The pages ended with an error before.
- Long names of templates and addresses no longer make the pages *Credits by year* and *Signing keys* wider than the screen. The same goes for
  the hidden texts for screen readers in tables on small screens, and columns with much content keep a readable width there.
- The handle that changes the size of an element in a design is easier to grab.

## 1.0.1

- Security: the page that checks PDF files no longer reads signatures larger than 256 KB, because a crafted file could use up the memory
  of the server. Such signatures are shown as not checkable.
- The capability `managetemplates` is now marked with the risk of data loss, because templates can delete the results of learners when a
  renewal begins.

## 1.0.0

- Alerts when someone issues or revokes unusually many credentials, when a quota runs low, when a certificate expires, and when the
  ledger, a connection or a payment needs attention. Staff see them on a page and get a message.
- The site checks the whole ledger every night.
- Time stamps (RFC 3161) for the last entry of the ledger. They show if the ledger is written again from the beginning.
- Binder for auditors: a ZIP file with credentials, approvals, ledger, time stamps and PDF files, and a program that checks it without
  the site.
- Course grades of the learner are frozen with the credential. Staff and auditors see them, the public does not.
- Time stamps can be set up without signed PDF files.
- Logos of tenants are readable in dark mode.
- New capabilities `exportbinder` and `viewalerts`.

## 0.11.0

- Paid renewal: a template can have a fee that holders pay on the page *My credentials* before they get the next credential. It uses the
  payment accounts and gateways of Moodle. *Payments for renewals* lists all payments.
- Print service: staff order printed copies, which are sent to a connection of the new kind. The service reports by the web service
  `tool_certledger_update_print_order` when they were shipped.
- `tool_certledger\api` for other plugins. The new activity `mod_certledger` uses it to show credentials in courses.
- New capabilities `managepayments`, `orderprints` and `updateprints`.
- Pages no longer use style classes that are deprecated in Moodle 5.

## 0.10.0

- Learners can add credentials to Apple Wallet and Google Wallet.
- Learners can add credentials to digital identity wallets by OpenID for Verifiable Credential Issuance 1.0. The credential is an
  SD-JWT that is bound to a key of the wallet.
- Data for smartcards: a list of the valid credentials from a template, with the content of an NFC tag and a signed text that
  readers can check offline.
- New kind of signing key, ES256. *Replace keys* creates it on sites that already have keys.

## 0.9.0

- Webhooks tell other systems, such as HR or access control, when a credential is issued, revoked or erased or expires. They are signed
  (Standard Webhooks), queued, and tried again for three days.
- Files with new and changed credentials for regulators, once a day, by https or with a program on the server.
- Web services `tool_certledger_check_credential` and `tool_certledger_check_person` for access control.
- Templates can name skills and occupations from ESCO and the level in the European Qualifications Framework. They are shown on the
  public page and are part of signed files.
- New capabilities `manageconnections` and `checkaccess`.
- Fixed: the check of the ledger could report a request, a decision or a review as changed if the clock moved on to the next second
  while it was saved.

## 0.8.0

- Tenants: a template can issue credentials in the name of another organisation, with its own name and website.
- Logo and colour of the tenant on the verification page.
- Links to credentials and QR codes can use a domain of the tenant that redirects to the site. It is checked before it is used.
- Prepaid credentials: a tenant can be limited to a number of credentials. Changes and deductions are in the ledger.
- *Credits by year* can be limited to one issuer, and the download names the issuer.
- New capability `managetenants`.

## 0.7.0

- Messages to holders 60, 30 and 7 days before a credential expires (can be changed), when it expires, and at the end of a grace
  period.
- A template can have a grace period, in which a credential is shown as *In grace period* instead of *Expired*.
- Renewal: a template can allow a new credential some days before the old one expires. If switched on, the learner's results in the
  courses are deleted at that time, so that the courses can be completed again.
- *Credits by year* for staff, with a list of all credentials of a year to download for regulators. Learners see their own credits
  under *My credentials*. The year can start in any month.
- Legal hold: the data of a credential are not erased until the hold has ended.
- New capability `legalhold`.

## 0.6.0

- Approval in stages: a template can name roles that have to approve, one after the other, before a credential is issued. This
  applies to every way to issue.
- Page *Approvals* for approvers, with details of each request and approval of several at once.
- Learners can add credentials from other issuers with a file; staff accept or reject them under *External credentials*.
- A credential can refer to a proctoring session, with the SHA-256 of its report.
- Daily message to approvers and reviewers if something waits for them, and a message to learners about the result of a review.
- Requests, decisions and reviews are in the ledger, and the check of the ledger covers them.
- New capabilities `approve`, `addexternal` and `reviewexternal`.
- Fixed: on Moodle 4.5, managers who are not administrators could not open the pages of the plugin.

## 0.5.0

- PDF files can be signed with a certificate (PAdES), from a .p12 file or with a program that uses an HSM or a cloud service, and
  with a time stamp (RFC 3161). It works with all three ways to make PDF files.
- Public page to check a PDF file: whether it is the one that was issued, whether something was added, and what its signatures are
  worth.
- *Signing keys* shows the certificate, warns 30 days before it expires, and has a button to test key, certificate and time stamp.
- The ledger records the certificate and the time stamp of each file.

## 0.4.0

- Signed files that learners download from *My credentials*: Open Badge 3.0 as JSON (Ed25519, `eddsa-jcs-2022`) and as JWT
  (RS256), and SD-JWT, from which name and user id can be left out.
- Page *Signing keys* to create, replace and withdraw keys. Private keys are encrypted. Every step is in the ledger, and the
  check of the ledger covers the keys.
- Public addresses with the keys and with signed lists of revoked credentials (W3C Bitstring Status List and IETF Token Status
  List).
- The verification page can show the name only to people who enter a PIN, which the recipient gives them.
- New capability `tool/certledger:managekeys`.

## 0.3.0

- PDF file for every credential, made by cron or when it is first opened. Its SHA-256 is in the ledger, and a changed file is
  not handed out.
- Studio to design documents in the browser: texts with fields, images, QR code, boxes and background. Formats A4, Letter and
  card (CR80).
- Preview of the real PDF file, also with bleed and crop marks.
- Print file with 3 mm bleed and crop marks for every credential.
- Chromium or WeasyPrint can make the PDF files instead of TCPDF.
- Credentials keep the design of the day of issue.

## 0.2.0

- Credentials are issued automatically when someone has completed all courses chosen in a template.
- Credentials can be issued from a CSV file, with a preview.
- Web service `tool_certledger_issue_credential`.
- Page *My credentials* for learners, with a link to share and a button for LinkedIn.
- Messages to the recipient when a credential is issued or revoked.
- The ledger records how a credential was issued.

## 0.1.0

First version, for testing only.

- Credential templates with description, credits and validity; every change raises the version.
- Credentials issued by hand. Template, dates and issuer are frozen when a credential is issued.
- Revocation with a public reason and an internal note.
- Public page to check a credential by its code.
- Hash chain over all actions, and a command that finds changes made directly in the database.
- Privacy export and erasure: names are deleted, credentials can still be checked.
