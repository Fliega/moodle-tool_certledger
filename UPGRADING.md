# Upgrading

Notes for developers and site administrators moving between versions of CertLedger.

## 0.5.0

- No changes to the database. PDF files are not signed until this is chosen in the settings. Files that exist already do not change.
- New action `certificate` in the ledger, with `issueid` 0 and the SHA-256 of a certificate when it is used for the first time. The
  entry `document` can have `certificate` and `timestamp`.
- The template `verify` uses the new template `result`. Themes that override `verify` should do the same.
- `verify_page` gets the details from the new class `credential_result`.

## 0.4.0

- New table `tool_certledger_keys`, new columns `statusindex`, `pin`, `pinfailures` and `pinpauseduntil` (credentials).
- The setting `showname` has a third value: 0 never, 1 everyone, 2 with PIN. Existing values keep their meaning.
- Nothing is signed until someone creates keys under *Signing keys*.
- New actions in the ledger: `statusindex` for credentials, and `keycreated`, `keyretired` and `keywithdrawn` with `issueid` 0.
- `claim::base64url()` moved to `signing\encoder`. `canonical_json::encode()` can allow decimals.
- Private keys and PINs are encrypted with the key in `secret` in the Moodle data folder. Move that folder along with the site.
  Without it, create new keys; new PINs are made by themselves.

## 0.3.0

- New table `tool_certledger_designs`, new columns `designid` (templates) and `filehash` (credentials).
- The payload has `format` 2: `template.design` is the SHA-256 of the design. Older credentials stay as they are and get the
  default design when their PDF file is made.
- New action `document` in the ledger, with the SHA-256 of the file and of the design. Its `actorid` is always 0.
- `chain::append()` has a fourth parameter `$actorid`. `ledger::payload()` is public and needs the hash of the design.
- Erasure deletes the PDF file. Its hash stays.

## 0.2.0

- New table `tool_certledger_courses`.
- `ledger::issue()` has a third parameter `$origin`, which goes into the ledger. Its `source` is `manual` if it is left out.
- Recipients now get messages. Site administrators can change this under *Notification settings*.
- The LinkedIn button is on. It can be turned off in the settings of the plugin.

## 0.1.0

First release. No upgrade steps.

- Write to the ledger only through `\tool_certledger\local\ledger`. Any other change is reported as damage.
- The payload of a credential is canonical JSON (sorted keys, no floats). `format` is 1.
- Never put personal details into the payload or the details of a log entry: they cannot be erased there.
