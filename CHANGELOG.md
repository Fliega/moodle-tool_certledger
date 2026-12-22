# Changelog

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
