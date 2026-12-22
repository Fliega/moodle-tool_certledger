# Changelog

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
