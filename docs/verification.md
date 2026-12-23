# Verification and audit

Reference for the public check, the check of the ledger, time stamps, alerts and the binder for auditors.

## Public check

Anyone with the code of a credential sees whether it is valid, in its grace period, expired or revoked. No login is
needed unless public verification is turned off. The check of PDF files is described in [Documents and
signatures](documents.md#checking-a-pdf-file).

### Name with a PIN

If *Show the name* is set to *Only with the PIN of the recipient*, learners find a PIN of six digits at each credential,
which they can replace at any time. After five wrong attempts, the PIN of that credential cannot be entered for 15
minutes.

## Checking the ledger

```
php admin/tool/certledger/cli/verify_ledger.php
```

(Moodle 5.1 and later: `public/admin/tool/certledger/cli/verify_ledger.php`.) The command lists every record that does
not match the ledger, including approvals, external credentials, signing keys and PDF files that are missing or changed,
and ends with status 1 if there is one. It also prints the hash of the last entry. Keep a copy of this hash outside of
Moodle. Someone with full access to the database could cut off the end of the ledger or write all of it again; only the
hash or a time stamp shows that.

The site does the same check every night. The page *Alerts* shows when it was done, and what was found.

### Time stamps for the ledger

If an authority for time stamps is set up, the last entry gets a time stamp after each nightly check without problems.
Nobody can get one for a day that has passed, so entries up to there cannot be written again without notice. This works
without signed PDF files, and can be turned off in the settings. The time stamps are in the database: keep a
[binder](#binder-for-auditors) outside of Moodle from time to time, as someone could delete them together with the
ledger.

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

Both numbers can be changed in the settings; 0 turns the alert off. Credentials that the site issues by itself, such as
for completed courses, do not count as unusual. Staff cannot close an alert about themselves and get no message about
it, so there should be at least two people with the capability.

## Binder for auditors

*Binder for auditors* makes a ZIP file for a period, for all credentials or those of one template or issuer:

- lists of the credentials, their approvals and the staff who acted (CSV),
- the credentials exactly as they were hashed, and the whole ledger (JSON lines),
- the time stamps of the ledger,
- the PDF files, if this is chosen (up to 2000 credentials),
- a text that explains the files and has the result of the check on that day,
- the SHA-256 of every file, and a program that checks all of this.

Auditors need only Python 3.8 or later, not the site:

```
python3 check_binder.py
```

The binder contains names of learners and staff. The ledger is always complete, also if one issuer is chosen, because
every entry needs the one before it; its entries have user ids but no names. The ledger notes who made a binder, for
which period, and the hash of its list of files, so it can be determined later whether a binder came from the site.
