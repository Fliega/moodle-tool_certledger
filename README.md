# CertLedger (tool_certledger)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

A Moodle admin tool that issues credentials, lets anyone check them, and notices when a record was changed behind its back.
It needs no other services.

**Early version (alpha):** for testing only.

## What it does

- **Templates** with description, credits (CEU, CPD) and validity.
- **Four ways to issue:** by hand, automatically when someone has completed a course or a path of several courses, from a CSV
  file, or by web service.
- **Page for learners** with their own credentials, a link to share and a button for LinkedIn. They get a message when a
  credential is issued or revoked.
- **Frozen records:** a credential keeps the template and its design as they were on the day of issue.
- **PDF files** in A4, Letter or card size (CR80), designed in the browser, with a QR code that leads to the public check. The
  SHA-256 of each file is in the ledger.
- **Signed PDF files** (PAdES) with a certificate of your organisation and a time stamp, if you set them up.
- **Check of PDF files:** anyone can upload a file and see whether it is the one that was issued.
- **Print files** with bleed and crop marks.
- **Public check:** anyone with the code sees whether a credential is valid, expired or revoked. No login needed.
- **Signed files:** Open Badges 3.0 and SD-JWT for wallets and verifiers, with published keys and lists of revoked credentials.
- **Name on request:** the public page can ask for a PIN before it shows the name.
- **Revocation** with a public reason and an internal note.
- **Tamper-evident ledger:** every action contains the hash of the one before it.
- **Erasure:** names are stored apart from the ledger. They can be deleted, and the credential can still be checked.

## Use

Everything is under *Site administration > Plugins > Admin tools > Credential ledger*. Create a template, then issue a
credential to a user. The page that opens is the public one; its address can be shared.

**Automatically:** choose the courses in the template. Whoever completes all of them gets the credential the next time cron
runs. People who had already completed all of them before the courses were chosen get nothing; use a file for them. After a
revocation or expiry, all courses have to be completed again for a new credential.

**From a file:** *Issue from a file* takes a CSV file whose first line names the columns. One of them has to be `username`,
`email` or `idnumber`. A preview shows which rows cannot be used before anything is issued. A file has at most 5000 people.

**By web service:** the function `tool_certledger_issue_credential` takes `templateid`, `userfield` (`username`, `email` or
`idnumber`) and `uservalue`, and returns the code and address of the credential. Add it to a service under *Site administration >
Server > Web services*. The id of a template is in the address of its edit page.

**Learners** find *My credentials* on their profile page.

## Designing documents

*Design* in the list of templates opens the studio. Elements can be moved with the mouse, with the arrow keys or by entering
numbers. Texts can contain fields such as `{recipient}`; a text that is too long for its area gets a smaller font. For logos,
signatures and backgrounds, add PNG or JPEG files under *Images* and save; then they can be chosen in the studio. A background
image is stretched to the whole page.

*Preview PDF* shows the real file. A new design applies to credentials issued from then on. Files are made in the default
language and time zone of the site.

Each credential has one file, which is made once. For a print shop, *Print file* in the list of credentials gives the same page
with 3 mm bleed and crop marks. It is in RGB, is not stored, and its hash is not in the ledger.

### Other ways to make the PDF

TCPDF, which is part of Moodle, needs no setup. Its fonts do not contain Chinese, Japanese or Korean. For these, install
Chromium (or Google Chrome) or WeasyPrint together with the fonts, and choose the program in the settings.

- The program runs on the web server and on the server that runs cron. It gets one file that contains everything.
- Chromium runs with its sandbox, which some containers do not allow. Then use WeasyPrint.
- If the program fails, no file is made and cron tries again. The plugin does not switch to TCPDF, because a file is final.
- Print files made this way have crop marks, but no TrimBox and BleedBox.

## Signature of PDF files

With a certificate, programs such as Adobe Acrobat show who issued a PDF file and warn about changes. Choose the way under *Settings*;
*Signing keys* shows the state of the certificate and has a button to test it. Files made from then on are signed.

- **.p12 file:** key, certificate and the certificates of the authorities above in one file, RSA or elliptic curve. Keep it outside of
  the web folder. Its password is stored encrypted. OpenSSL 3 cannot open some old files; export them again with AES.
- **Program:** for a key in an HSM or a cloud service. The program gets data on its input and writes the signature to its output:
  SHA-256 with RSA (PKCS #1 v1.5) or with ECDSA (DER). It gets no arguments and has 30 seconds. For example:

  ```
  #!/bin/sh
  exec pkcs11-tool --module /usr/lib/hsm.so --pin env:HSM_PIN --id 01 --sign --mechanism SHA256-RSA-PKCS
  ```

- **Time stamp:** a service as in RFC 3161 confirms when a file was signed, so the signature can still be checked after the
  certificate has expired. The service gets only a hash.

The signature follows PAdES, level B-B, or B-T with a time stamp. It certifies the document, which means that no changes are allowed. If
key, certificate or time stamp do not work, no file is made and cron tries again. Renew the certificate in time.

Whether Acrobat trusts the certificate depends on who issued it; only certificates from the *Adobe Approved Trust List* are trusted
everywhere. Previews and print files are not signed.

## Checking a PDF file

`/admin/tool/certledger/scan.php` compares a file (up to 20 MB) with the ledger. It is open to everyone if public verification is on.
Files are not stored.

| Result | Meaning |
| --- | --- |
| Exactly the file that was issued | Its SHA-256 is in the ledger. The page also shows whether the credential is still valid |
| Not the file that was issued | It starts with an issued file, but something was added |
| Not issued here, or changed | There is no such file in the ledger. This includes scans, printouts and files saved again |

For signatures, the page shows whether the signed part was changed, and whether this site has used the certificate. It does not check
whether other certificates, or the authority of a time stamp, deserve trust. It cannot check RSA-PSS or signatures with SHA-1.

## Signed files

An administrator creates the keys under *Signing keys*. From then on, learners find *Signed files for wallets and verifiers* at
each valid credential under *My credentials*:

| File | Signature | Contains the name |
| --- | --- | --- |
| Open Badge 3.0 (JSON) | Ed25519, `eddsa-jcs-2022` | Yes |
| Open Badge 3.0 (JWT) | RS256 | Yes |
| SD-JWT (`dc+sd-jwt`) | Ed25519 | Only if the learner chooses it; the same goes for the user id |

Files are made when they are downloaded and are not stored. They are not bound to a device or wallet: whoever has a file can show
it. Some badge services accept only Ed25519 signatures of the kind `eddsa-rdfc-2022`; use the JWT there.

**Keys.** Replace them from time to time: older files stay valid. Withdraw a key only if someone else may know it, because
everything signed with it becomes invalid. Private keys are encrypted with the key in the folder `secret` of the Moodle data.

**The address of the site is its identity.** It is part of every file, so files become useless if the address changes. The site
should use https.

**Addresses for verifiers**, all under `/admin/tool/certledger/` and open to everyone, even if public verification is off:

| Address | Content |
| --- | --- |
| `issuer.php` | Issuer and public keys (Controlled Identifier Document) |
| `issuer.php?view=jwks` | Public keys as JSON Web Key Set |
| `issuer.php?view=metadata` | Issuer metadata for SD-JWT |
| `status.php?list=0` | Revoked credentials, W3C Bitstring Status List |
| `status.php?list=0&format=jwt` | Revoked credentials, IETF Token Status List |

The lists contain only bits at random positions, no codes and no names. Verifiers may keep them for five minutes.

Some SD-JWT verifiers look for the metadata at a fixed place that a plugin cannot provide. For a site at the root of its domain, add
this to Apache:

```
RewriteRule ^/\.well-known/jwt-vc-issuer/admin/tool/certledger/issuer\.php$ /admin/tool/certledger/issuer.php?view=metadata [PT]
```

## Name with a PIN

If *Show the name* is set to *Only with the PIN of the recipient*, learners find a PIN of six digits at each credential, which they
can replace at any time. After five wrong attempts, the PIN of that credential cannot be entered for 15 minutes.

## Checking the ledger

```
php admin/tool/certledger/cli/verify_ledger.php
```

(Moodle 5.1 and later: `public/admin/tool/certledger/cli/verify_ledger.php`.) The command lists every record that does not
match the ledger, including signing keys and PDF files that are missing or changed, and ends with status 1 if there is one. It
also prints the hash of the last entry. Keep a copy of this hash outside of Moodle. Someone with full access to the database could
cut off the end of the ledger or write all of it again; only the hash shows that.

## Capabilities

| Capability | Default | Allows |
| --- | --- | --- |
| `tool/certledger:managetemplates` | Manager | Create, change and archive templates |
| `tool/certledger:issue` | Manager | Issue credentials |
| `tool/certledger:revoke` | Manager | Revoke credentials (also needs `viewledger`) |
| `tool/certledger:viewledger` | Manager | See all credentials |
| `tool/certledger:managekeys` | Nobody (administrators only) | Create, replace and withdraw signing keys |

## Privacy

The plugin stores the name and user id of each recipient, the PDF file with the name, and who issued, revoked or erased a
credential. Erasure deletes name, user id, PIN and PDF file of the recipient. Signed files that the recipient has downloaded are
out of reach. The log keeps the user ids of the staff who acted, because its entries cannot change.

The verification page shows the name of the recipient to anyone who has the code. This can be turned off or tied to a PIN in the
settings, and public verification can be turned off.

The authority for time stamps, if there is one, gets a hash of the signature. PDF files that someone checks are not stored.

The LinkedIn button sends name, dates and code of a credential to LinkedIn, but only when the learner opens it. It can be turned
off in the settings.

## Installation

1. Copy the plugin to `admin/tool/certledger` (Moodle 5.1 and later: `public/admin/tool/certledger`), or upload the ZIP file
   under *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications*.

Requires Moodle 4.5 LTS or later and PHP 8.1 or later. Uninstalling deletes all credentials.

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
