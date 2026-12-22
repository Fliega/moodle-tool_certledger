# Changelog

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
