<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="CertLedger. Four credentials, each tied to an entry in a chain of hashes. Somebody has changed the expiry of credential 43 from 2026 to 2031 in the database. The check reports: Credential 43 does not match the chain."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-tool_certledger/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/verification.md"><img src="docs/images/button-check.svg" width="194" alt="How the check works"></a>
<a href="docs/issuing.md"><img src="docs/images/button-issue.svg" width="144" alt="Ways to issue"></a>
</p>

CertLedger issues certificates from Moodle and keeps a record that can be checked. Each entry contains the hash of the one before
it, so a date changed directly in the database, as above, is found. It is made for the questions that come years later:

<table>
<tr>
<td width="50%" valign="top"><b>An employer: is this certificate real?</b><br>Scan the QR code. The page says valid, in its grace period, expired or revoked, without a login. A PDF file can be checked there too.</td>
<td width="50%" valign="top"><b>An auditor: show me last year.</b><br>Download a binder, a ZIP file with the credentials, the ledger and a program that checks it all without your site.</td>
</tr>
<tr>
<td valign="top"><b>A learner: how do I renew it?</b><br>A message comes 60, 30 and 7 days before the expiry. <i>My credentials</i> has the PDF file and a link to share.</td>
<td valign="top"><b>A teacher: may they enter the laboratory?</b><br>The separate activity <a href="https://github.com/Fliega/moodle-mod_certledger">Credential</a> opens a course section only for people whose credential is valid.</td>
</tr>
</table>

> [!WARNING]
> Somebody with full access to the database could also write the whole ledger again. Only a copy of the last hash outside of
> Moodle, or a time stamp from an outside service, shows that. [Set up one of the two](docs/verification.md#checking-the-ledger).

<details>
<summary><b>How a credential comes into being</b>: by hand, after a course, from a CSV file, by web service</summary>

<br>

If you want, one or more people approve it first. The template, the design and the course grades are frozen on that day, so later
changes to the template do not touch it. You draw the PDF file in the browser.

</details>

<details>
<summary><b>What you can connect</b>: signatures, wallets, print services. Nothing is needed.</summary>

<br>

| Topic | Guide |
|---|---|
| Signed PDF files with your own certificate | [Documents](docs/documents.md) |
| Open Badges, Apple Wallet, Google Wallet, digital identity wallets | [Signed files and wallets](docs/signed-files-and-wallets.md) |
| Web services, webhooks, files for regulators, print, access control | [Integrations](docs/integrations.md) |
| Credentials in the name of other organisations | [Tenants](docs/tenants.md) |
| What is stored, and what an erasure removes | [Privacy](docs/privacy.md) |

</details>

<details>
<summary><b>What it cannot do</b></summary>

<br>

- A QR code or card can be copied. It does not prove who shows it.
- Tenants share one site: staff with the rights of the plugin see the credentials of all of them.
- A pass in Apple Wallet or Google Wallet does not change after a revocation.
- Signed files contain the address of your site. If it changes, they become useless.

The [full list](docs/reference.md#known-limitations) is in the reference.

</details>

**Install** the ZIP under *Site administration > Plugins > Install plugins*, Moodle 4.5 to 5.3, with cron. Create a template under
*Plugins > Admin tools > Credential ledger*. Uninstalling the plugin deletes all credentials.

## Quality

<details>
<summary>420 unit tests, and five kinds of tampering in the database, all found. Not tried with real wallet, payment or print accounts.</summary>

<br>

| What | How much (version 1.0.6; the rows marked * were measured with 1.0.4) |
|---|---|
| Unit tests | 420 tests with 3,652 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 36 scenarios with 709 steps in Chrome, Moodle 4.5 and 5.3 |
| JavaScript tests | 21 tests of the editor for certificates |
| Tampering * | changed expiry, status, recipient and ledger entry, and a deleted file: all found |
| Load * | 300 learners, 450 credentials with PDF files, a CSV file with 302 rows, 20 requests at the same time |
| Outages * | webhook receiver with error 503 or silent, silent time stamp service, ended session |
| Update * | credentials, public addresses and files of the last version unchanged |

Not tested: real accounts at Apple Wallet, Google Wallet, LinkedIn or a payment provider, a real print service, a commercial time
stamp authority, and browsers other than Chrome. The [test plan](docs/TEST_PLAN.md) lets you try it on your own site.

</details>

---

<p align="center"><a href="docs/reference.md">Reference</a> | <a href="CHANGELOG.md">Changes</a> | <a href="UPGRADING.md">Upgrading</a> | <a href="SUPPORT.md">Help</a> | <a href="SECURITY.md">Security</a> | <a href="LICENSE">GPL v3 or later</a>, by <a href="http://fliega.com">Fliega</a>, no warranty</p>
