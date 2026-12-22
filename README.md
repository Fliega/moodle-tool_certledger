# CertLedger (tool_certledger)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

A Moodle admin tool that issues credentials, lets anyone check them, and notices when a record was changed behind its back.
It needs no other services.

**Early version (alpha):** it issues credentials by hand and has no PDF files or digital signatures yet.

## What it does

- **Templates** with description, credits (CEU, CPD) and validity.
- **Frozen records:** a credential keeps the template as it was on the day of issue.
- **Public check:** anyone with the code sees whether a credential is valid, expired or revoked. No login needed.
- **Revocation** with a public reason and an internal note.
- **Tamper-evident ledger:** every action contains the hash of the one before it.
- **Erasure:** names are stored apart from the ledger. They can be deleted, and the credential can still be checked.

## Use

Everything is under *Site administration > Plugins > Admin tools > Credential ledger*. Create a template, then issue a
credential to a user. The page that opens is the public one; its address can be shared.

## Checking the ledger

```
php admin/tool/certledger/cli/verify_ledger.php
```

(Moodle 5.1 and later: `public/admin/tool/certledger/cli/verify_ledger.php`.) The command lists every record that does not
match the ledger and ends with status 1 if there is one. It also prints the hash of the last entry. Keep a copy of this hash
outside of Moodle. Someone with full access to the database could cut off the end of the ledger or write all of it again;
only the hash shows that.

## Capabilities

| Capability | Default | Allows |
| --- | --- | --- |
| `tool/certledger:managetemplates` | Manager | Create, change and archive templates |
| `tool/certledger:issue` | Manager | Issue credentials |
| `tool/certledger:revoke` | Manager | Revoke credentials (also needs `viewledger`) |
| `tool/certledger:viewledger` | Manager | See all credentials |

## Privacy

The plugin stores the name and user id of each recipient, and who issued, revoked or erased a credential. Erasure deletes name
and user id of the recipient. The log keeps the user ids of the staff who acted, because its entries cannot change.

The verification page shows the name of the recipient to anyone who has the code. This can be turned off in the settings, and
so can public verification.

## Installation

1. Copy the plugin to `admin/tool/certledger` (Moodle 5.1 and later: `public/admin/tool/certledger`), or upload the ZIP file
   under *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications*.

Requires Moodle 4.5 LTS or later and PHP 8.1 or later. Uninstalling deletes all credentials.

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
