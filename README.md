# CertLedger (tool_certledger)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

A Moodle admin tool that issues credentials, lets anyone check them, and notices when a record was changed behind its back.
It needs no other services.

**Early version (alpha):** it has no PDF files or digital signatures yet.

## What it does

- **Templates** with description, credits (CEU, CPD) and validity.
- **Four ways to issue:** by hand, automatically when someone has completed a course or a path of several courses, from a CSV
  file, or by web service.
- **Page for learners** with their own credentials, a link to share and a button for LinkedIn. They get a message when a
  credential is issued or revoked.
- **Frozen records:** a credential keeps the template as it was on the day of issue.
- **Public check:** anyone with the code sees whether a credential is valid, expired or revoked. No login needed.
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

The LinkedIn button sends name, dates and code of a credential to LinkedIn, but only when the learner opens it. It can be turned
off in the settings.

## Installation

1. Copy the plugin to `admin/tool/certledger` (Moodle 5.1 and later: `public/admin/tool/certledger`), or upload the ZIP file
   under *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications*.

Requires Moodle 4.5 LTS or later and PHP 8.1 or later. Uninstalling deletes all credentials.

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
