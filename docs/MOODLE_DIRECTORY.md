# Listing for the Moodle Marketplace

## Name

CertLedger: certificates and digital credentials

## Short summary

Issue PDF certificates in Moodle after course completion, by hand or from a CSV file. With QR code check, expiry dates, renewal, approval, Open Badges 3.0 and a log that shows later changes. For Moodle 4.5 to 5.3.

## Description

"How many fire safety certificates did you issue last year, who approved them, and how do I know that nobody has changed a date since?"

If an auditor asks you this, a folder with PDF files is not much help. CertLedger is an admin tool for training providers, schools and companies that issue certificates in Moodle and have to answer for them later. It makes the certificates, reminds people before they run out, and keeps a record that can be checked.

**A year in the life of one certificate**

You create the template "Fire safety": valid for 365 days, with a grace period of 14 days, for everybody who completes two courses. A manager has to approve each one.

Kim finishes the second course, the manager approves, and the certificate is issued on 10 March 2026. Kim finds it under My credentials, with the PDF file and a link to pass on. In 2027, Kim gets a message on 9 January, on 8 February and on 3 March. On 10 March the certificate expires. For 14 days the public page says "In grace period", then "Expired".

Suppose somebody opens the database in between and writes 2031 instead of 2027. The check that runs every night reports it, because each entry in the log contains a fingerprint of the one before.

**Can an employer check it without an account?**

Yes. They scan the QR code and see whether the certificate is valid, expired or revoked. They can also upload the PDF file to find out if it is the one you issued. Please decide early about the name: at first, everybody who has the code can see it. You can ask for a PIN instead, or hide the name.

**And the auditor?**

Gets a ZIP file for the period they ask about, with the credentials, the approvals and the whole log. A small program inside checks it on their own computer, without your site.

**Is the log really proof?**

Not alone. Somebody with full control of the database could write all of it again. To rule that out, keep a copy of the last fingerprint outside Moodle, or connect a time stamp service.

**Know this before the first real certificate**

If you uninstall the plugin, all credentials are deleted. People who completed the courses before you made the template get nothing by themselves; use a CSV file for them. To renew, people can take the courses again, but for this Moodle has to delete their old results there. That option is off until you choose it. And a QR code can be copied. It shows that a certificate is real, not who is holding it.

I have tried it with 300 learners and 450 credentials, in Chrome. Wallets of Apple and Google, print services and payment have not been tried with real accounts.

**From the ZIP to the first PDF**

1. Install the plugin and see that cron runs. Reminders and automatic issuing need it.
2. Go to Site administration > Plugins > Admin tools > Credential ledger > Settings and choose who may see names.
3. Create a template. Under Design you arrange the PDF in the browser, from A4 to the size of a bank card.
4. Issue one to yourself and scan it with your phone.

At first, managers issue and see everything, and teachers can only approve where a template asks for their role. Nobody can approve their own certificate.

**The companion for courses**

CertLedger needs no other plugin. There is one that needs CertLedger, the activity mod_certledger. With it, a certificate from here can open or close parts of a course. If you want that, add it afterwards.

**Names, and what happens when somebody wants to be forgotten**

The plugin stores names, PDF files, course grades on the day of issue, and who issued or approved. Names are kept apart from the log. If a person asks for deletion through Moodle, name and file go, and the entry can still be checked. The user numbers of staff stay in the log. Data go to other systems only if you connect one, or if a learner presses the LinkedIn button, which you can switch off.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. CertLedger. Four credentials, each tied to an entry in a chain of hashes. Somebody has changed the expiry of credential 43 from 2026 to 2031 in the database. The check reports: Credential 43 does not match the chain.
2. List of issued certificates with name, course grades, date of issue and expiry. Most are valid, one is revoked, one is in its grace period, one has expired and one is under legal hold.
3. The design page for the certificate "Fire safety". On the left a preview of the certificate with one line selected, on the right the page format, the list of elements and the position in millimetres.
4. A request for the certificate "Fire safety" with the completed courses and grades. The teacher has approved it with a note, and the manager can now approve or reject it.
5. A learner's page My credentials. The certificate is in its grace period until 5 January 2027. The open list of notifications shows three reminders sent before it expired.
6. The public page to check a certificate, seen without logging in. For the code entered it shows the certificate "Forklift operation" as revoked, with the date and the reason.
7. The page Alerts. The check of the ledger has found a certificate that no longer matches the record. One alert is open, an earlier one was closed after the problem was solved.

## Tags

certificate, digital credentials, Open Badges, certificate verification, QR code, CPD, compliance training, recertification

## Links

- Source code: https://github.com/Fliega/moodle-tool_certledger
- Documentation: https://github.com/Fliega/moodle-tool_certledger#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_certledger/issues
