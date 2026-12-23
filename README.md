# CertLedger (tool_certledger)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

A Moodle admin tool that issues credentials, lets anyone check them, and notices when a record was changed behind its back.
It needs no other services.

## What it does

- **Templates** with description, credits (CEU, CPD) and validity.
- **Four ways to issue:** by hand, automatically when someone has completed a course or a path of several courses, from a CSV
  file, or by web service.
- **Approval:** a template can ask for the approval of one or more roles, one after the other, before a credential is issued.
- **Page for learners** with their own credentials, a link to share and a button for LinkedIn. They get a message when a
  credential is issued or revoked.
- **Credentials from other issuers:** learners add their certificates, and staff check them.
- **Proctoring:** a credential can refer to a supervised session in another system.
- **Frozen records:** a credential keeps the template, its design and the course grades of the learner as they were on the day of issue.
  The grades are for staff and auditors only.
- **PDF files** in A4, Letter or card size (CR80), designed in the browser, with a QR code that leads to the public check. The
  SHA-256 of each file is in the ledger.
- **Signed PDF files** (PAdES) with a certificate of your organisation and a time stamp, if you set them up.
- **Check of PDF files:** anyone can upload a file and see whether it is the one that was issued.
- **Tenants:** issue credentials in the name of other organisations, with their own name, logo, colour and domain, and with a
  number of prepaid credentials.
- **Connections to other systems:** signed webhooks for HR and access control, and files for regulators.
- **Access control:** a web service that says whether a credential or a person counts right now.
- **European frameworks:** skills and occupations from ESCO, and the level in the EQF.
- **Print files** with bleed and crop marks, and **printed copies** from a print service.
- **In courses:** the activity [Credential](https://github.com/Fliega/moodle-mod_certledger), a plugin of its own, shows the credential
  in a course and lets other activities depend on it.
- **Public check:** anyone with the code sees whether a credential is valid, in its grace period, expired or revoked. No login needed.
- **Signed files:** Open Badges 3.0 and SD-JWT for wallets and verifiers, with published keys and lists of revoked credentials.
- **Wallets:** learners add credentials to Apple Wallet, Google Wallet or a digital identity wallet (OpenID4VCI).
- **Alerts** on unusual issuing, problems with the ledger, low quotas, broken connections and certificates that expire.
- **Binder for auditors:** a ZIP file that proves the credentials of a period and can be checked without the site.
- **Data for smartcards:** a list for card printers and NFC chips.
- **Name on request:** the public page can ask for a PIN before it shows the name.
- **Expiry and renewal:** messages before the expiry, grace period, and courses that are reset so that they can be completed again.
- **Paid renewal:** holders pay a fee before they get the next credential, with the payment gateways of Moodle.
- **Credits by year** for each learner, and a list of all credentials of a year for regulators.
- **Legal hold** for credentials whose data must not be erased.
- **Revocation** with a public reason and an internal note.
- **Tamper-evident ledger:** every action contains the hash of the one before it.
- **Erasure:** names are stored apart from the ledger. They can be deleted, and the credential can still be checked.

## Screenshots

![Design of a credential with a live preview](docs/screenshots/design.png)

![Alerts](docs/screenshots/alerts.png)

![Binder for auditors](docs/screenshots/binder.png)

![My credentials on a phone in dark mode](docs/screenshots/my-credentials-dark.png)

## Use

Everything is under *Site administration > Plugins > Admin tools > Credential ledger*. Create a template, then issue a
credential to a user. The page that opens is the public one; its address can be shared.

**Automatically:** choose the courses in the template. Whoever completes all of them gets the credential the next time cron
runs. People who had already completed all of them before the courses were chosen get nothing; use a file for them. After a
revocation or expiry, all courses have to be completed again for a new credential. See *Expiry and renewal*.

**From a file:** *Issue from a file* takes a CSV file whose first line names the columns. One of them has to be `username`,
`email` or `idnumber`. The columns `proctoringreference` and `proctoringhash` are optional. A preview shows which rows cannot be used before anything is issued. A file has at most 5000 people.

**By web service:** the function `tool_certledger_issue_credential` takes `templateid`, `userfield` (`username`, `email` or
`idnumber`) and `uservalue`, and returns the code and address of the credential. If the template needs approval, `requestid` is set
and the other values are 0 or empty. `proctoringreference` and `proctoringhash` are optional. Add it to a service under *Site administration >
Server > Web services*. The id of a template is in the address of its edit page.

**Learners** find *My credentials* on their profile page.

## Approval

Choose the roles under *Approval stage* in a template. A credential is then requested instead of issued, whichever way it comes
about, and people with these roles have to approve it in this order. The last approval issues it. One refusal ends the request.

- A role counts if someone has it for the whole site, in a course category, or in one of the *Courses to complete*. In a course, the
  person has to be enrolled.
- Nobody can approve their own credential, one they asked for, or two stages of the same credential. This goes for administrators
  too: they need the role like everybody else.
- Only roles with the capability `tool/certledger:approve` can be chosen.
- Approvers find *Approvals* on their profile page. Once a day, they get a message if something waits for them; the time can be changed
  under *Scheduled tasks*.
- Approvals count for the version of the template they were given for. If the template or its design changes, approval of the
  waiting credentials starts again.
- Each decision is in the ledger with the user id of the approver. The internal note is not, so that it can be erased.

After a refusal, courses have to be completed again before another request is made automatically.

## Expiry and renewal

Holders get a message 60, 30 and 7 days before a credential expires, and when it has expired. The days can be changed in the
settings. The messages are sent once a day by the task *Messages on expiry, and renewal of credentials*. The status itself does not
depend on cron.

Under *Expiry and renewal*, a template has three more fields:

- **Grace period:** for some days after the expiry, the credential is shown as *In grace period*. Like the expiry, this is fixed on
  the day of issue. Signed files contain only the expiry.
- **Renewal before expiry:** from then on, a new credential can be issued in any of the usual ways while the old one is still valid.
  The new one is valid from its day of issue; the old one stays as it is.
- **Reset courses for renewal:** off by default, because it **deletes data of the learner** when renewal begins.

Moodle lets a learner complete a course only once. With the reset, the learner can do so again:

| Deleted, for this learner only | Kept |
| --- | --- |
| Attempts, submissions and answers in activities that count towards completion or have a grade | Contributions to forums, glossaries, databases, wikis, workshops and chats |
| All grades in the course (the grade history stays) | Enrolment and groups |
| Completion of the activities and of the course | Exceptions such as more time in a quiz |

- This uses the way in which each activity deletes data for privacy requests. Activities without that keep their data.
- A post in a forum counts again at once if completion depends on the number of posts. The same goes for conditions such as a date
  that has passed. Do not let the completion of the course depend on these alone.
- It also affects other templates with the same courses. If a course was already reset since a credential was issued, it is not
  reset again for that one.
- Nothing is deleted while a new credential waits for approval, or while any credential of the learner is under legal hold.
- Learners get a message in advance only if one of the messages before the expiry is sent earlier than renewal begins.

## Paid renewal

With a *Fee for renewal* in a template, holders pay on the page *My credentials* for the next credential. The first one is free. You need
a payment account with a gateway, which administrators set up under *Site administration > General > Payments*.

- **Without courses in the template,** the new credential is issued as soon as the payment has arrived. If the template needs approval,
  it is requested then. This is possible from the beginning of the renewal period until the credential or its grace period ends.
- **With courses,** the holder has to complete them again and to pay, in any order.
- The holder pays the fee that the template has on that day.
- Staff can always issue a credential without a payment, for example after a transfer to a bank account.

*Payments for renewals* lists all payments. A payment *waits* if something is still missing, such as courses, approval or quota; it is
used for the next credential. *Not needed, refund* means that there was nothing left to pay for, for example because two windows were
open. The plugin cannot send money back: do that with the payment service, then choose *Mark as refunded*.

## Credits by year

*Credits by year* adds up the credits of all learners. They count in the year of issue, also after the expiry, but not after a
revocation. Learners see their own credits under *My credentials*. If your professional body has another year, choose its first month in
the settings. Credentials from other issuers do not count, as they have no credits.

The download has one line for each credential issued in the year, including expired, revoked and erased ones: name on the day of
issue, ID number, credential, credits, dates, status and code. Records that do not match the ledger are marked. Each download is in the
logs of Moodle. The formats are those of the site, such as CSV and Excel.

## Legal hold

If data must be kept, for example because of a dispute, choose *Place legal hold* in the list of credentials. Until it ends:

- privacy requests do not erase the credential, its PDF file and the approval behind it. This is made up for when the hold ends;
- no course of this person is reset for a renewal.

It does not stop other parts of Moodle from deleting data, such as the deletion of a course or a privacy request that also covers
quiz attempts. A credential under legal hold can be revoked. Beginning and end are in the ledger; the internal note is not.

## Tenants

A tenant is an organisation in whose name the site issues credentials. Add it under *Tenants* and choose it as *Issuer* in a template.
By default, only administrators can manage tenants.

- **Name and website** are part of the credential, its PDF file and its signed files. Credentials already issued keep them.
- **Logo and colour** are shown on the verification page. For PDF files, add the logo to the design of the template.
- *Credits by year* and its download can be limited to one issuer.

Tenants do not separate access: staff with the capabilities of the plugin see the credentials of all tenants. Signed files are signed
with the keys of the site for all tenants.

### Domain

Links to credentials, including the QR code in PDF files, can use a domain of the tenant. Moodle answers at one address only, so the
domain has to redirect to it. For example with nginx, together with a certificate for the domain:

```
server {
    listen 443 ssl;
    server_name certificates.example.com;
    return 301 https://moodle.example.com$request_uri;
}
```

If Moodle is in a subfolder, add the folder before `$request_uri`. The address in the browser changes to that of the site. When you
save the tenant, the site opens `/admin/tool/certledger/issuer.php` at the domain and accepts it only if that leads back to the site.

PDF files never change. If the redirect stops working, the QR codes in them stop working too, and whoever owns the domain decides
where they lead. Keep the domain for as long as the credentials matter.

### Quota

Under *Quota*, a tenant can be limited to prepaid credentials. Each credential issued uses up one, in the same step in which it is
issued. This includes renewals. A revocation does not give it back. If none are left:

| Way to issue | What happens |
| --- | --- |
| By hand, by web service | There is a message, and nothing is issued |
| From a file | The preview warns; rows without quota are left out and listed |
| Completed courses | The credential waits. This is tried again every hour, and once a day for renewals |
| Last approval | There is a message, and the request keeps waiting |

Changes of the quota and each deduction are in the ledger, and the check of the ledger compares them with the balance. The quota
limits only templates of the tenant: whoever can manage templates can also choose another issuer.

## Connections to other systems

Add them under *Connections*. By default, only administrators can manage them, because they decide where personal details are sent.

| Way | What is sent | When |
| --- | --- | --- |
| Webhook | A message (JSON) for each credential that is issued, revoked or erased or expires | The next time cron runs |
| Files by https | A CSV file with all credentials that were issued, revoked or erased since the last file | Once a day |
| Files with a program | The same file, given to a program on the server, for example for SFTP | Once a day |
| Print service | An order for printed copies (JSON) with the print file and the postal address | The next time cron runs |

A connection can be limited to the credentials of one issuer. Addresses have to start with `https://`, redirects are not followed,
and the *HTTP security* settings of the site apply. If the other system needs a token, it is sent as `Authorization: Bearer`.

### Webhooks

Issuing never waits for another system. Messages are queued together with the change and sent by the task *Send webhooks*, every minute
by default. A message is accepted if the answer has a status from 200 to 299. Otherwise it is tried again, less and less often, for three
days. *Details* in the list of connections shows what waits and what has failed, and has a button to send failed messages again.

```json
{
  "type": "credential.expired",
  "timestamp": "2026-12-22T10:00:00Z",
  "data": {
    "code": "0123456789abcdef0123456789abcdef",
    "url": "https://moodle.example.com/admin/tool/certledger/verify.php?code=0123456789abcdef0123456789abcdef",
    "status": "expired",
    "granted": false,
    "template": {"id": 3, "name": "Fire safety"},
    "issuer": {"id": 0, "name": "Example Academy"},
    "issued": "2025-12-22T10:00:00Z",
    "expires": "2026-12-22T10:00:00Z",
    "graceuntil": null,
    "revoked": null,
    "reason": null,
    "person": {"id": 42, "idnumber": "P-1", "granted": true}
  }
}
```

- `type` is `credential.issued`, `credential.grace`, `credential.expired`, `credential.revoked`, `credential.erased` or
  `connection.test`.
- `timestamp` is when it happened, but `data` is always the state at the time of sending. So messages that arrive late or in another
  order do no harm: the last one that was sent is right.
- `status` is `active`, `grace`, `expired`, `revoked` or `damaged` (the record does not match the ledger). `granted` is true for the
  first two.
- `person.granted` says whether the person has any credential from this template that counts. **Use this one to block access:** after a
  renewal, the old credential expires while the person has a new one.
- `person` has `name` and `email` only if this is switched on for the connection. After `credential.erased`, it is null, and you
  should delete what you have stored about the person with this code.

Messages are signed as in [Standard Webhooks](https://www.standardwebhooks.com/), for which there are libraries in many languages. The
site shows the secret once, when you save the connection. Without a library: calculate HMAC-SHA256 of
`{webhook-id}.{webhook-timestamp}.{body}` with the part of the secret after `whsec_`, decoded from Base64, as the key. The result in
Base64 has to be the part of the header `webhook-signature` after `v1,`. Refuse messages with an old time stamp, and ignore a
`webhook-id` that you have already seen.

### Files for regulators

The task *Send files with new and changed credentials to regulators* runs once a day; the time can be changed under *Scheduled tasks*. Nothing
is sent if nothing has changed. The columns are `recipient`, `status`, `idnumber`, `credential`, `issuer`, `credits`, `issued`, `expires`,
`revoked` and `code`. The files are in UTF-8, and texts that a spreadsheet would take for a formula
start with an apostrophe. An expiry is no change, as the date is in the file.

If a file cannot be sent, the next one contains the same credentials again. The other side should therefore use `code` as the key. Files by
https are sent with POST and have the same signature as webhooks.

For SFTP and other ways, enter a program in the settings. It gets the file on its input, and the ID of the connection and the name of the
file as arguments. It has five minutes. For example:

```
#!/bin/sh
cat > "/tmp/$2" && echo "put /tmp/$2" | sftp -b - -i /etc/moodle/regulator.key moodle@sftp.example.org
status=$?; rm -f "/tmp/$2"; exit $status
```

Every file that was sent is in the logs of Moodle.

### Print service

With a connection of this kind, *Order printed copy* appears in the list of credentials. Staff enter name, postal address and number of
copies (up to 20). A connection for one issuer comes before one for all issuers. The order is sent with POST and signed like a webhook:

```json
{
  "type": "print.ordered",
  "timestamp": "2026-12-22T10:00:00Z",
  "data": {
    "reference": "0f1e2d3c4b5a69788796a5b4c3d2e1f0",
    "copies": 1,
    "recipient": "Ada Lovelace",
    "address": "12 St James's Square\nLondon\nUnited Kingdom",
    "credential": {
      "code": "0123456789abcdef0123456789abcdef",
      "url": "https://moodle.example.com/admin/tool/certledger/verify.php?code=0123456789abcdef0123456789abcdef",
      "name": "Fire safety",
      "issuer": "Example Academy"
    },
    "file": {
      "name": "0f1e2d3c4b5a69788796a5b4c3d2e1f0.pdf",
      "type": "application/pdf",
      "sha256": "...",
      "content": "(Base64)"
    }
  }
}
```

- If the service cannot be reached, the order is tried again, as any task in Moodle. The same order always has the same `reference`,
  so the service can ignore one it already has.
- The service reports with the web service `tool_certledger_update_print_order`: `reference`, `status` (`shipped` or `failed`), and
  if it likes `tracking` and `problem`. Its account needs only `tool/certledger:updateprints` and `webservice/rest:use`.
- *Printed copies* shows all orders. Those that wait or have failed can be sent again or cancelled. Holders see their orders and the
  number of the parcel under *My credentials*.

Print services rarely accept this format as it is. In most cases, a small program has to translate between the two.

## Access control

Two functions answer whether a credential counts now, which means that it is valid or in its grace period and matches the ledger:

| Function | Parameters |
| --- | --- |
| `tool_certledger_check_credential` | `code`: the code or the whole address from the QR code |
| `tool_certledger_check_person` | `templateid`, `userfield` (`username`, `email` or `idnumber`) and `uservalue` |

Both return `granted`, `status`, `code`, `templateid` and `validuntil` (0 if it never expires or is not granted), but no names. For someone
unknown or suspended, `status` is `none`, as for someone without a credential.

Create an account for the gate with a role that has only `tool/certledger:checkaccess` and `webservice/rest:use`, and a token for it.

- A QR code can be copied. `check_credential` alone does not show that the person at the gate is the holder.
- The plugin does not control doors. What happens without a connection has to be decided in the access control system, and must never
  keep anyone from leaving.

## European frameworks

Under *European frameworks* in a template, enter skills or occupations with their address (*concept URI*) from the
[ESCO portal](https://esco.ec.europa.eu/) and their name, and choose the level in the European Qualifications Framework. They are frozen in
the credential, shown on the public page, and part of Open Badges (`alignment`) and SD-JWT files. The plugin does not check with ESCO
whether address and name belong together.

## Credentials from other issuers

Learners add a certificate with its file (PDF, PNG or JPEG) under *My credentials*. Staff compare the details with the file under
*External credentials* and accept or reject it. After that, details and file cannot be changed without the check of the ledger
noticing. Learners can delete a certificate unless it was accepted.

These credentials are not issued by the site. They have no public page, and *Accepted* says only that someone has compared them.

## Proctoring

A credential can carry the id of a supervised session in another system and the SHA-256 of its report. Both are entered when the
credential is issued. Staff see them in the ledger and approvers in the request; the public does not. They are stored like the name,
so erasure deletes them. No recordings or biometric data are stored.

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
  certificate has expired. The service gets only a hash. It is also used for the [ledger](#time-stamps-for-the-ledger).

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
whether other certificates, or the authority of a time stamp, deserve trust. It cannot check RSA-PSS, signatures with SHA-1, or
signatures larger than 256 KB.

## Signed files

An administrator creates the keys under *Signing keys*. From then on, learners find *Signed files for wallets and verifiers* at
each valid credential under *My credentials*:

| File | Signature | Contains the name |
| --- | --- | --- |
| Open Badge 3.0 (JSON) | Ed25519, `eddsa-jcs-2022` | Yes |
| Open Badge 3.0 (JWT) | RS256 | Yes |
| SD-JWT (`dc+sd-jwt`) | Ed25519 | Only if the learner chooses it; the same goes for the user id |

Files are made when they are downloaded and are not stored. They are not bound to a device or wallet: whoever has a file can show
it. See *Wallets* for credentials that are. Some badge services accept only Ed25519 signatures of the kind `eddsa-rdfc-2022`; use the JWT there.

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

## Wallets

Learners find *Add to a wallet* at each credential under *My credentials* that is valid or in its grace period, once at least one of
the three kinds is set up in the settings under *Wallets*. *Signing keys* shows whether the files and certificates work.

A wallet has a copy of the credential. If the credential is revoked, renewed or erased later, passes in Apple Wallet and Google
Wallet do not change. The QR code on them leads to the public check, which always shows the current status; check that, not the pass.

**Apple Wallet** needs a membership in the Apple Developer Program:

1. Create a *Pass Type ID* and a certificate for it. Export certificate and key as a `.p12` file.
2. Put the file on the server, outside of the web folder. Do the same with the intermediate certificate *Worldwide Developer
   Relations* that has issued yours, unless it is part of the `.p12` file.
3. Enter paths and password in the settings. The certificate is valid for about a year; *Signing keys* warns 30 days before its end.

**Google Wallet** needs an issuer account in the Google Pay & Wallet Console:

1. Create a service account in Google Cloud with a key (JSON), turn on the Google Wallet API, and invite the account in the console.
2. Put the file with the key on the server, outside of the web folder. Enter its path and the issuer ID in the settings.

Google shows passes only to test accounts until it has approved the issuer account. Name and details of the credential go to Google
when the learner presses the button.

**Digital identity wallets** get an SD-JWT by OpenID for Verifiable Credential Issuance 1.0. The learner scans a QR code and enters
a PIN; both work once and for ten minutes. In contrast to a file to download, the credential is bound to a key of the wallet, and
the wallet asks each time whether to show the name. This needs https, a signing key of the kind ES256 (sites with older keys choose
*Replace keys* once), and two addresses that a plugin cannot provide. For a site at the root of its domain, add this to Apache:

```
RewriteRule ^/\.well-known/openid-credential-issuer/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=credentials [PT]
RewriteRule ^/\.well-known/oauth-authorization-server/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=authorization [PT]
```

or this to nginx:

```
rewrite ^/\.well-known/openid-credential-issuer/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=credentials last;
rewrite ^/\.well-known/oauth-authorization-server/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=authorization last;
```

*Test the addresses* under *Signing keys* opens both. If wallets get as far as the PIN and then fail, the web server may keep the header
`Authorization` from PHP; Apache with PHP-FPM needs `CGIPassAuth On`. Wallets that accept only issuers with a certificate from a
trust list, as planned for official documents in the European Union, will refuse these credentials.

## Data for smartcards

Staff who can see all credentials find *Data for smartcards* in the menu of the plugin. It is a list (CSV, Excel and others) with the valid
credentials from one template, for a card printer or for whoever writes the chips. The plugin does not write cards itself.

| Column | Content |
| --- | --- |
| `recipient`, `idnumber` | Name and ID number of the person |
| `credential`, `issuer`, `issued`, `expires` | Details to print |
| `code`, `url` | Code and address for the public check |
| `ndef` | Content of an NFC tag (NDEF file, hexadecimal) that opens the address on a phone |
| `token` | Signed text without a name (JWT, ES256) that a reader can check offline with the keys of the site; empty without such a key |

Card and tag can be copied, and an offline reader does not know about a revocation. Use the web services under *Access control* where
this matters. Each download is in the logs of Moodle.

## Name with a PIN

If *Show the name* is set to *Only with the PIN of the recipient*, learners find a PIN of six digits at each credential, which they
can replace at any time. After five wrong attempts, the PIN of that credential cannot be entered for 15 minutes.

## Checking the ledger

```
php admin/tool/certledger/cli/verify_ledger.php
```

(Moodle 5.1 and later: `public/admin/tool/certledger/cli/verify_ledger.php`.) The command lists every record that does not
match the ledger, including approvals, external credentials, signing keys and PDF files that are missing or changed, and ends with status 1 if there is one. It
also prints the hash of the last entry. Keep a copy of this hash outside of Moodle. Someone with full access to the database could
cut off the end of the ledger or write all of it again; only the hash or a time stamp shows that.

The site does the same check every night. The page *Alerts* shows when it was done, and what was found.

### Time stamps for the ledger

If an authority for time stamps is set up, the last entry gets a time stamp after each nightly check without problems. Nobody can get
one for a day that has passed, so entries up to there cannot be written again without notice. This works without signed PDF files, and
can be turned off in the settings. The time stamps are in the database: keep a [binder](#binder-for-auditors) outside of Moodle from
time to time, as someone could delete them together with the ledger.

## Alerts

The page *Alerts* shows what staff should look at. Everyone who may open it also gets a message about new alerts.

| Alert | Checked | Closes by itself |
| --- | --- | --- |
| Someone issued or revoked more than 100 credentials within an hour | Every 10 minutes | No |
| A tenant has fewer than 10 prepaid credentials left | Every 10 minutes | When it has more |
| A certificate for PDF files or Apple Wallet expires within 30 days or does not work | Every 10 minutes | When it was replaced |
| A connection to another system does not work | Every 10 minutes | When it works again |
| A payment has to be returned | Every 10 minutes | When it is marked as refunded |
| The ledger has problems, or did not get its time stamp | Every night | When the next check finds nothing |

Both numbers can be changed in the settings; 0 turns the alert off. Credentials that the site issues by itself, such as for completed
courses, do not count as unusual. Nobody can close an alert about themselves or gets a message about it, so there should be at least two
people with the capability.

## Binder for auditors

*Binder for auditors* makes a ZIP file for a period, for all credentials or those of one template or issuer:

- lists of the credentials, their approvals and the staff who acted (CSV),
- the credentials exactly as they were hashed, and the whole ledger (JSON lines),
- the time stamps of the ledger,
- the PDF files, if you choose this (up to 2000 credentials),
- a text that explains the files and has the result of the check on that day,
- the SHA-256 of every file, and a program that checks all of this.

Auditors need only Python 3.8 or later, not the site:

```
python3 check_binder.py
```

The binder contains names of learners and staff. The ledger is always complete, also if you choose one issuer, because every entry needs
the one before it; its entries have user ids but no names. The ledger notes who made a binder, for which period, and the hash of its list of
files, so you can tell later whether a binder came from the site.

## Capabilities

| Capability | Default | Allows |
| --- | --- | --- |
| `tool/certledger:managetemplates` | Manager | Create, change and archive templates |
| `tool/certledger:issue` | Manager | Issue credentials |
| `tool/certledger:revoke` | Manager | Revoke credentials (also needs `viewledger`) |
| `tool/certledger:viewledger` | Manager | See all credentials and credits, download the list of a year and data for smartcards |
| `tool/certledger:legalhold` | Manager | Place credentials under legal hold and end it (also needs `viewledger`) |
| `tool/certledger:approve` | Teacher, non-editing teacher, manager | Approve credentials, if the template names a role of the person |
| `tool/certledger:addexternal` | Every user | Add own credentials from other issuers |
| `tool/certledger:reviewexternal` | Manager | See and review credentials from other issuers |
| `tool/certledger:managetenants` | Nobody (administrators only) | Create and change tenants and their quota |
| `tool/certledger:managepayments` | Manager | See payments for renewals and mark them as refunded |
| `tool/certledger:orderprints` | Manager | Order printed copies and see all orders (the button in the list also needs `viewledger`) |
| `tool/certledger:updateprints` | Manager | Report by web service on orders for printed copies |
| `tool/certledger:manageconnections` | Nobody (administrators only) | Create and change connections to other systems |
| `tool/certledger:checkaccess` | Manager | Ask by web service whether a credential or a person counts |
| `tool/certledger:exportbinder` | Manager | Download binders for auditors with all credentials |
| `tool/certledger:viewalerts` | Manager | See and close alerts, and get messages about them |
| `tool/certledger:managekeys` | Nobody (administrators only) | Create, replace and withdraw signing keys |

## Privacy

The plugin stores the name and user id of each recipient, the PDF file with the name, and who issued, revoked or erased a
credential. It also stores requests with the decisions and notes of approvers, references to proctoring sessions, course grades on the day of issue, and the details and
files of external credentials. Erasure deletes name, user id, PIN and PDF file of the recipient, the notes, references and grades, and all
external credentials. Under legal hold, this waits until the hold has ended. Signed files that the recipient has downloaded are
out of reach. The log keeps the user ids of the staff who acted, because its entries cannot change.

The verification page shows the name of the recipient to anyone who has the code. This can be turned off or tied to a PIN in the
settings, and public verification can be turned off.

The authority for time stamps, if there is one, gets a hash of the signature or of the last entry of the ledger. Alerts can name a member of
staff; an erasure of that person deletes them. Binders that staff have downloaded are out of reach of an erasure. PDF files that someone checks are not stored.

Connections, if there are any, send data to other systems. Webhooks contain code, name and dates of the credential with user ID and ID number
of the recipient, and name and email address only if this is switched on. Files for regulators contain name and ID number. After an
erasure, these systems are told, but they have to delete their data themselves. The list of messages to other systems has no
personal details; it is part of the data a person can export.

Payments are stored by the payment subsystem of Moodle and the gateway; the plugin stores only which credential they were for. A print
service gets name, postal address and the credential itself. The site deletes the address when the copy was shipped or the order
cancelled, and after 90 days at the latest. An erasure deletes orders and payments, also in Moodle's payment subsystem. The payment service has
its own records; keep there what you need for your accounts.

Wallets get data only when the learner chooses this: Google gets name, issuer, dates and code of the credential; a digital identity
wallet also gets the user id; a pass for Apple Wallet goes to the device of the learner. Passes and credentials in wallets, and lists
for smartcards that staff have downloaded, are out of reach of an erasure. Offers to wallets are deleted when they were used, or a
day after they have expired.

The LinkedIn button sends name, dates and code of a credential to LinkedIn, but only when the learner opens it. It can be turned
off in the settings.

## Installation

1. Copy the plugin to `admin/tool/certledger` (Moodle 5.1 and later: `public/admin/tool/certledger`), or upload the ZIP file
   under *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications*.

Requires Moodle 4.5 LTS or later and PHP 8.1 or later. Uninstalling deletes all credentials.

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
