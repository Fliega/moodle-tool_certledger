# CertLedger for Moodle

An admin tool that issues credentials, lets anyone verify them, and detects records that were changed outside the
plugin.

[![CI](https://github.com/Fliega/moodle-tool_certledger/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-tool_certledger/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-tool_certledger?include_prereleases&label=release)](https://github.com/Fliega/moodle-tool_certledger/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Documentation](#documentation) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Design page of a credential with format, background and elements next to a live preview](docs/screenshots/design.png)

## Overview

Organisations that issue certificates for training have to show later who received which credential, whether it still
counts, and that the records were not altered. CertLedger issues credentials for users of a Moodle site and freezes the
template, the design and the course grades as they were on the day of issue. Every action is an entry in a ledger that
contains the hash of the entry before it, so changes made directly in the database are found.

The plugin works without other services. Signatures with a certificate of the organisation, time stamps, wallets,
webhooks and print services are optional and are set up by administrators. The separate activity
[Credential](https://github.com/Fliega/moodle-mod_certledger) shows a credential in a course and lets other activities
depend on it.

## Features

### Issuing

- Templates with description, credits (CEU, CPD) and validity
- Issue by hand, automatically after the completion of one or several courses, from a CSV file, or by web service
- Approval by one or more roles, one after the other, before a credential is issued
- Tenants: credentials in the name of other organisations, with their own name, logo, colour, domain and prepaid quota
- Skills and occupations from ESCO, and the level in the European Qualifications Framework
- Reference to a supervised session in an external proctoring system

### Documents

- PDF files in A4, Letter or card size (CR80), designed in the browser, with a QR code for the public check
- SHA-256 of each file in the ledger, and optional signatures (PAdES) with a time stamp
- Print files with bleed and crop marks, and orders for printed copies from a print service

### Verification and audit

- Public page that shows whether a credential is valid, in its grace period, expired or revoked; no login needed
- Public check of an uploaded PDF file against the issued one
- Name on the public page for everyone with the code, only with a PIN, or never
- Nightly check of the whole ledger, a command for the same check, and optional time stamps (RFC 3161)
- Alerts on unusual issuing, problems with the ledger, low quotas, broken connections and expiring certificates
- Binder for auditors: a ZIP file with the credentials of a period that can be checked without the site

### Learners

- Page with their own credentials, a link to share and a button for LinkedIn
- Messages when a credential is issued, revoked or about to expire
- Signed files: Open Badges 3.0 and SD-JWT, with published keys and lists of revoked credentials
- Apple Wallet, Google Wallet and digital identity wallets (OpenID4VCI)
- Certificates from other issuers, added by learners and checked by staff

### Lifecycle and integration

- Expiry, grace period and renewal, optionally with courses that are reset so that they can be completed again
- Paid renewal with the payment gateways of Moodle
- Credits by year for each learner, and a list of all credentials of a year for regulators
- Revocation with a public reason, and legal hold for data that must not be erased
- Signed webhooks, daily files for regulators, web services for access control, and data for smartcards

## Screenshots

**Alerts for staff**

![Alerts page with the last check of the ledger and an open alert about an unusual number of credentials](docs/screenshots/alerts.png)

**Binder for auditors**

![Page to create a binder for auditors](docs/screenshots/binder.png)

**My credentials on a phone in the dark theme**

<img src="docs/screenshots/my-credentials-dark.png" width="300" alt="Credential of a learner with buttons to download the PDF file, copy the link, check it and add it to LinkedIn">

## Compatibility

| | |
| --- | --- |
| Component | `tool_certledger` |
| Install path | `admin/tool/certledger` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.4 (stable) |
| Dependencies | None |

Optional programs and accounts: Chromium or WeasyPrint for PDF files in Chinese, Japanese, Korean or
Indian scripts, a signing certificate, a time stamp authority, and accounts for Apple Wallet and Google Wallet.

## Quality

Version 1.0.4, 26 December 2026:

| What | How much |
| --- | --- |
| Unit tests | 360 tests with 2,469 checks on Moodle 5.3 (PostgreSQL and MariaDB) and Moodle 4.5 (PostgreSQL and MariaDB) |
| Browser tests | 25 scenarios with 526 steps in Chrome, Moodle 5.3 |
| Load | 300 learners, 450 credentials and PDF files, a CSV file with 302 rows, 20 requests at the same time |
| Outages | Webhook receiver with error 503 and without an answer, time stamp service without an answer, ended session |
| Tampering | Changed expiry, status, recipient and entry of the ledger, and a deleted file: all found |
| Pages | Main pages at 390, 768, 1366 and 1920 pixels, light and dark |
| Update | Credentials, public addresses and files of the last version are unchanged after the update |

Not tested: real accounts at Apple Wallet, Google Wallet, LinkedIn or a payment provider, a real print service, a commercial
time stamp authority, and other browsers than Chrome. These figures do not replace a trial on your own site. The
[test plan](docs/TEST_PLAN.md) has all cases, the test data and the measured times.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-tool_certledger/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `admin/tool/certledger`
   (`public/admin/tool/certledger` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Make sure that cron runs. Automatic issuing, messages, webhooks and the nightly check depend on it.

> **Warning:** Uninstalling the plugin deletes all credentials.

## Configuration

*Site administration > Plugins > Admin tools > Credential ledger > Settings*

| Setting | Default | Purpose |
| --- | --- | --- |
| Public verification | On | Anyone with the code can check a credential without logging in |
| Show the name | To everyone who has the code | Name on the verification page: everyone, only with a PIN, or never |
| LinkedIn | On | Link to add a valid credential to a LinkedIn profile |
| Messages before expiry | 60, 30, 7 | Days before the expiry on which holders get a message |
| Credits: first month of the year | January | Start of the year for credits |
| PDF made by | Moodle (TCPDF) | TCPDF, Chromium or WeasyPrint, with the path of the program |
| Program that sends files | Empty | Sends files for regulators, for example with SFTP |
| Sign PDF files | No | Signature with a .p12 file or a program (HSM, cloud service) |
| Time stamp authority | Empty | Address, user and password of a service as in RFC 3161 |
| Time stamps for the ledger | On | Daily time stamp for the last entry, if an authority is set up |
| Credentials within an hour | 100 | Threshold of the alert on unusual issuing; 0 turns it off |
| Prepaid credentials left | 10 | Threshold of the alert on low quotas; 0 turns it off |
| Wallets | Off | Digital identity wallets, Apple Wallet and Google Wallet |

Signing with a program and digital identity wallets need additional steps on the server. Examples are in [Signature of
PDF files](docs/documents.md#signature-of-pdf-files) and [Wallets](docs/signed-files-and-wallets.md#wallets).

## Usage

1. Open *Site administration > Plugins > Admin tools > Credential ledger* and create a template.
2. Choose *Design* in the list of templates to change the PDF file.
3. Issue a credential to a user, or choose courses in the template to issue it automatically.
4. Share the address of the page that opens. Learners find *My credentials* on their profile page.

## Documentation

| Guide | Content |
| --- | --- |
| [Issuing and renewing credentials](docs/issuing.md) | Ways to issue, approval, expiry, renewal, fees, credits, legal hold, ESCO, external credentials, proctoring |
| [Documents and signatures](docs/documents.md) | Design, PDF renderers, signatures, check of a PDF file |
| [Tenants](docs/tenants.md) | Issuers, domains, quota |
| [Integrations](docs/integrations.md) | Web services, webhooks, files for regulators, print service, access control, smartcards |
| [Signed files and wallets](docs/signed-files-and-wallets.md) | Open Badges, SD-JWT, signing keys, addresses for verifiers, wallets |
| [Verification and audit](docs/verification.md) | PIN, check of the ledger, time stamps, alerts, binder for auditors |
| [Privacy](docs/privacy.md) | Stored data, erasure, data sent to other systems |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `tool/certledger:managetemplates` | Manager | Create, change and archive templates |
| `tool/certledger:issue` | Manager | Issue credentials |
| `tool/certledger:revoke` | Manager | Revoke credentials (also needs `viewledger`) |
| `tool/certledger:viewledger` | Manager | See all credentials and credits, download the list of a year and data for smartcards |
| `tool/certledger:legalhold` | Manager | Place credentials under legal hold and end it (also needs `viewledger`) |
| `tool/certledger:approve` | Teacher, non-editing teacher, manager | Approve credentials, if the template names a role of the person |
| `tool/certledger:addexternal` | Every user | Add own credentials from other issuers |
| `tool/certledger:reviewexternal` | Manager | See and review credentials from other issuers |
| `tool/certledger:managetenants` | None (administrators only) | Create and change tenants and their quota |
| `tool/certledger:managepayments` | Manager | See payments for renewals and mark them as refunded |
| `tool/certledger:orderprints` | Manager | Order printed copies and see all orders (the button in the list also needs `viewledger`) |
| `tool/certledger:updateprints` | Manager | Report by web service on orders for printed copies |
| `tool/certledger:manageconnections` | None (administrators only) | Create and change connections to other systems |
| `tool/certledger:checkaccess` | Manager | Ask by web service whether a credential or a person counts |
| `tool/certledger:exportbinder` | Manager | Download binders for auditors with all credentials |
| `tool/certledger:viewalerts` | Manager | See and close alerts, and get messages about them |
| `tool/certledger:managekeys` | None (administrators only) | Create, replace and withdraw signing keys |

## Web services

| Function | Purpose |
| --- | --- |
| `tool_certledger_issue_credential` | Issue a credential, or request it if the template needs approval |
| `tool_certledger_check_credential` | Whether a credential counts now |
| `tool_certledger_check_person` | Whether a person has a credential from a template that counts now |
| `tool_certledger_update_print_order` | Report of a print service on an order |

## Security and privacy

- Names are stored apart from the ledger. After an erasure, the credential can still be checked. The user ids of staff
  who acted stay in the ledger, because its entries cannot change.
- The Privacy API is implemented for export and erasure. Under legal hold, erasure waits until the hold has ended.
- By default, the verification page shows the name of the recipient to anyone who has the code. The course grades frozen
  with a credential are for staff and auditors only.
- Data leave the site only through functions that are set up or used: connections, print services, payments, wallets,
  time stamps (a hash only) and the LinkedIn button. [Privacy](docs/privacy.md) lists the data for each of them.
- Files, passes, lists and binders that were downloaded are out of reach of an erasure.
- Private signing keys and PINs are encrypted with the key in the folder `secret` of the Moodle data. Move this folder
  along with the site.

## Known limitations

- Someone with full access to the database can cut off or rewrite the ledger. Only a copy of the last hash outside of
  Moodle or a time stamp shows that.
- *Reset courses for renewal* deletes data of the learner in these courses. It is off by default.
- Tenants do not separate access. Staff with the capabilities of the plugin see the credentials of all tenants.
- A QR code, card or NFC tag can be copied and does not prove who presents it. Offline readers do not know about
  revocations.
- Passes in Apple Wallet and Google Wallet do not change after a revocation, renewal or erasure.
- The address of the site is part of every signed file. The files become useless if the address changes.
- The plugin does not send money back, control doors, write cards, or check ESCO entries.
- Print services rarely accept the order format directly; in most cases, a small program has to translate it.
- Wallets that accept only issuers from a trust list refuse these credentials.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)
- Notes on upgrades for administrators and developers: [UPGRADING.md](UPGRADING.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
