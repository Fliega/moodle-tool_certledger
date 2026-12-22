# Upgrading

Notes for developers and site administrators moving between versions of CertLedger.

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
