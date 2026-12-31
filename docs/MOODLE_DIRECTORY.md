# Listing for the Moodle Marketplace

## Name

CertLedger: certificates and digital credentials

## Short summary

Issue PDF certificates in Moodle after course completion, by hand or from a CSV file. With QR code check, expiry dates, renewal, approval, Open Badges 3.0 and a log that shows later changes. For Moodle 4.5 to 5.3.

## Description

`Admin tool` `admin/tool/certledger`

Certificates in Moodle that can still be checked years later. CertLedger is an admin tool that issues them, reminds people before they run out and keeps a record of every step. It works alone; the activity **mod_certledger** is an optional companion.

**Highlights**

- **Issue**: after course completion, by hand or from a CSV file, with approval if you like
- **Your design**: arrange the PDF in the browser, from A4 to the size of a bank card
- **QR code**: anybody can check if a certificate is valid, expired or revoked
- **Expiry**: reminders, a grace period and renewal
- **A record that shows changes**: the check every night finds an altered date
- **For auditors**: one file with certificates, approvals and the record, to be checked without your site
- **Open Badges 3.0**: and wallets, if you connect them
- **With mod_certledger**: a certificate opens or closes parts of a course. **report_complianceplus** can show the certificates in its reports

*Limits: Uninstalling deletes all certificates. The record alone is no proof against somebody who controls the database. Wallets, print services and payment are not yet tried with real accounts.*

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
