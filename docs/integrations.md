# Integrations

Reference for the web services, webhooks, files for regulators, print services, access control and data for smartcards.

## Issuing by web service

The function `tool_certledger_issue_credential` takes `templateid`, `userfield` (`username`, `email` or `idnumber`) and
`uservalue`, and returns the code and address of the credential. If the template needs approval, `requestid` is set and
the other values are 0 or empty. `proctoringreference` and `proctoringhash` are optional. Add it to a service under
*Site administration > Server > Web services*. The id of a template is in the address of its edit page.

## Connections to other systems

Add them under *Connections*. By default, only administrators can manage them, because they decide where personal
details are sent.

| Way | What is sent | When |
| --- | --- | --- |
| Webhook | A message (JSON) for each credential that is issued, revoked or erased or expires | The next time cron runs |
| Files by https | A CSV file with all credentials that were issued, revoked or erased since the last file | Once a day |
| Files with a program | The same file, given to a program on the server, for example for SFTP | Once a day |
| Print service | An order for printed copies (JSON) with the print file and the postal address | The next time cron runs |

A connection can be limited to the credentials of one issuer. Addresses have to start with `https://`, redirects are not
followed, and the *HTTP security* settings of the site apply. If the other system needs a token, it is sent as
`Authorization: Bearer`. A stored token belongs to one server: it is removed when the protocol, host or port of the address
changes, so enter the token again with the new address.

Nothing is sent to a server whose certificate this one does not trust; the details of the connection then show "SSL
certificate problem". If such a server uses a certificate authority of your own, set `curl.cainfo` in the `php.ini` of the
web server and of the command line to a file that holds the usual authorities and yours.

### Webhooks

Issuing never waits for another system. Messages are queued together with the change and sent by the task *Send
webhooks*, every minute by default. A message is accepted if the answer has a status from 200 to 299. Otherwise it is
tried again, less and less often, for three days. *Details* in the list of connections shows what waits and what has
failed, and has a button to send failed messages again.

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
- `timestamp` is when it happened, but `data` is always the state at the time of sending. Messages that arrive late or
  in another order therefore do no harm: the last one that was sent is right.
- `status` is `active`, `grace`, `expired`, `revoked` or `damaged` (the record does not match the ledger). `granted` is
  true for the first two.
- `person.granted` says whether the person has any credential from this template that counts. **Use this one to block
  access:** after a renewal, the old credential expires while the person has a new one.
- `person` has `name` and `email` only if this is switched on for the connection. After `credential.erased`, it is null,
  and the receiving system should delete what it has stored about the person with this code.

Messages are signed as in [Standard Webhooks](https://www.standardwebhooks.com/), for which there are libraries in many
languages. The site shows the secret once, when the connection is saved. Without a library: calculate HMAC-SHA256 of
`{webhook-id}.{webhook-timestamp}.{body}` with the part of the secret after `whsec_`, decoded from Base64, as the key.
The result in Base64 has to be the part of the header `webhook-signature` after `v1,`. Refuse messages with an old time
stamp, and ignore a `webhook-id` that was already received.

### Files for regulators

The task *Send files with new and changed credentials to regulators* runs once a day; the time can be changed under
*Scheduled tasks*. Nothing is sent if nothing has changed. The columns are `recipient`, `status`, `idnumber`,
`credential`, `issuer`, `credits`, `issued`, `expires`, `revoked` and `code`. The files are in UTF-8, and texts that a
spreadsheet would take for a formula start with an apostrophe. An expiry is no change, as the date is in the file.

If a file cannot be sent, the next one contains the same credentials again. The other side should therefore use `code`
as the key. Files by https are sent with POST and have the same signature as webhooks.

For SFTP and other ways, enter a program in the settings. It gets the file on its input, and the ID of the connection
and the name of the file as arguments. It has five minutes. For example:

```
#!/bin/sh
cat > "/tmp/$2" && echo "put /tmp/$2" | sftp -b - -i /etc/moodle/regulator.key moodle@sftp.example.org
status=$?; rm -f "/tmp/$2"; exit $status
```

Every file that was sent is in the logs of Moodle.

### Print service

With a connection of this kind, *Order printed copy* appears in the list of credentials. Staff enter name, postal
address and number of copies (up to 20). A connection for one issuer comes before one for all issuers. The order is sent
with POST and signed like a webhook:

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

- If the service cannot be reached, the order is tried again, as any task in Moodle. The same order always has the same
  `reference`, so the service can ignore one it already has.
- The service reports with the web service `tool_certledger_update_print_order`: `reference`, `status` (`shipped` or
  `failed`), and optionally `tracking` and `problem`. Its account needs only `tool/certledger:updateprints` and
  `webservice/rest:use`.
- *Printed copies* shows all orders. Those that wait or have failed can be sent again or cancelled. Holders see their
  orders and the number of the parcel under *My credentials*.

Print services rarely accept this format as it is. In most cases, a small program has to translate between the two.

## Access control

Two functions answer whether a credential counts now, which means that it is valid or in its grace period and matches
the ledger:

| Function | Parameters |
| --- | --- |
| `tool_certledger_check_credential` | `code`: the code or the whole address from the QR code |
| `tool_certledger_check_person` | `templateid`, `userfield` (`username`, `email` or `idnumber`) and `uservalue` |

Both return `granted`, `status`, `code`, `templateid` and `validuntil` (0 if it never expires or is not granted), but no
names. For someone unknown or suspended, `status` is `none`, as for someone without a credential.

Create an account for the gate with a role that has only `tool/certledger:checkaccess` and `webservice/rest:use`, and a
token for it.

- A QR code can be copied. `check_credential` alone does not show that the person at the gate is the holder.
- The plugin does not control doors. What happens without a connection has to be decided in the access control system,
  and must never keep anyone from leaving.

## Data for smartcards

Staff who can see all credentials find *Data for smartcards* in the menu of the plugin. It is a list (CSV, Excel and
others) with the valid credentials from one template, for a card printer or for whoever writes the chips. The plugin
does not write cards itself.

| Column | Content |
| --- | --- |
| `recipient`, `idnumber` | Name and ID number of the person |
| `credential`, `issuer`, `issued`, `expires` | Details to print |
| `code`, `url` | Code and address for the public check |
| `ndef` | Content of an NFC tag (NDEF file, hexadecimal) that opens the address on a phone |
| `token` | Signed text without a name (JWT, ES256) that a reader can check offline with the keys of the site; empty without such a key |

Card and tag can be copied, and an offline reader does not know about a revocation. Use the web services under [Access
control](#access-control) where this matters. Each download is in the logs of Moodle.
