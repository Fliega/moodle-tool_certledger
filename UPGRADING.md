# Upgrading

Notes for developers and site administrators moving between versions of CertLedger.

## 1.0.0

- New tables `tool_certledger_alerts` and `tool_certledger_anchors`.
- New tasks `watch_ledger` (every 10 minutes) and `check_ledger` (nightly). The nightly check reads every credential and PDF file, so it can
  take a while on large sites.
- Managers get the capabilities `tool/certledger:viewalerts` and `tool/certledger:exportbinder`, and messages about new alerts.
- If an authority for time stamps is set up, the ledger uses it from now on. Turn off *Time stamps for the ledger* in the settings if you
  pay for each one.
- New claim `grades` if the template names courses in which the learner has a grade. Older credentials have none. Themes that override
  `approval` or `ledger` should add it.
- New action `binder` in the ledger, with `issueid` 0 and the hash of the list of files.

## 0.11.0

- New tables `tool_certledger_payments` and `tool_certledger_prints`. New columns `renewalfee`, `feecurrency` and `feeaccountid` in
  `tool_certledger_templates`. Renewal stays free until someone enters a fee.
- Managers get the capabilities `tool/certledger:managepayments`, `orderprints` and `updateprints`. Nothing can be ordered until
  someone adds a print service under *Connections*.
- Plugins should use only `\tool_certledger\api` and the events. Everything under `local` can change without notice.
- Credentials issued by a payment have the origin `payment` and no actor (0) in the ledger. The same now goes for credentials that are
  issued for completed courses without a request.
- Themes that override `deliveries`, `ledger` or `my` should add the new parts.

## 0.10.0

- New table `tool_certledger_offers`. All wallets are off until they are set up in the settings.
- Sites with signing keys have no key of the kind ES256. Digital identity wallets and the column `token` of the data for smartcards need
  one: choose *Replace keys* under *Signing keys*. Files signed before stay valid.
- `key_store::is_ready()` is still true without this key, as files to download do not need it.
- The IETF Token Status List is signed with ES256 as soon as there is such a key, no longer with Ed25519. Verifiers have to go by `alg` and
  `kid` in its header.
- New public page `oid4vci.php`. Wallets need two rewrite rules on the web server; see the README.
- Everyone with `tool/certledger:viewledger` can download the data for smartcards, which have names and ID numbers.
- Themes that override `keys` or `my` should add the new parts.

## 0.9.0

- New tables `tool_certledger_connections` and `tool_certledger_deliveries`. New columns `skills` and `eqflevel` in
  `tool_certledger_templates`, and an index on `graceuntil` in `tool_certledger_issues`. Nothing is sent until someone adds a connection.
- New tasks `send_webhooks` (every minute) and `send_reports` (daily). Only expiries after the first run of `send_webhooks` are sent.
- The payload has `format` 5 with `template.skills` and `template.eqf`. Older credentials stay as they are.
- Managers get the capability `tool/certledger:checkaccess`.
- `ledger::issue()`, `ledger::add()`, `ledger::revoke()` and `ledger::erase()` queue messages for webhooks in their transaction.
- Themes that override `result` should add the new parts.

## 0.8.0

- New table `tool_certledger_tenants` and new column `tenantid` in `tool_certledger_templates` and `tool_certledger_issues`. After the
  upgrade it is 0 everywhere, which means the site itself. Nothing changes until someone adds a tenant.
- The payload has `format` 4 with `issuer.tenant`. Older credentials stay as they are and belong to the site.
- `ledger::issue()`, `ledger::add()` and `requests::sign()` can throw `tenant\quota_exception` (`error:quota`). So can the web service
  `tool_certledger_issue_credential`.
- `ledger::payload()` needs `tenantid` in the template.
- `sharing::public_url()` returns the address for people, at the domain of the tenant. `sharing::verify_url()` stays the identity of
  a credential in signed files. The web service returns the first one in `verifyurl`.
- New action `quota` in the ledger, with `issueid` 0. The entry `issued` has `charged` if it was deducted from a quota.
- The download of *Credits by year* has the new column *Issuer* after *Credential*.
- Themes that override `credits`, `import`, `result` or `templates` should add the new parts.

## 0.7.0

- New table `tool_certledger_notices`. New columns `gracedays`, `renewaldays` and `resetcourses` (templates), `graceuntil`,
  `credits`, `legalhold`, `holdnote` and `eraseonrelease` (credentials). Credits of older credentials are copied from their payload.
- No template has a grace period or renewal after the upgrade. Messages about the expiry start with the next run of the new task
  `process_lifecycle`, also for credentials issued before. Nobody is told of an expiry more than 30 days ago. To send nothing
  before the expiry, empty *Messages before expiry* in the settings.
- The payload has `format` 3 with `graceuntil`. Older credentials stay as they are and have no grace period.
- `ledger::status()` can return `grace`. The record has to contain `graceuntil`.
- `ledger::has_valid()` is false as soon as a credential can be renewed, although it is still valid.
- `ledger::erase()` does nothing at first if the credential is under legal hold. It is erased after the release.
- New actions in the ledger: `held`, `released` and `coursesreset` (with the course ids, `actorid` 0).
- Themes that override `my`, `ledger`, `result` or `templates` should add the new parts.

## 0.6.0

- New tables `tool_certledger_stages`, `tool_certledger_requests`, `tool_certledger_signoffs` and `tool_certledger_external`. No
  template has stages after the upgrade, so nothing changes until someone adds them.
- Teachers get the capability `tool/certledger:approve`. It has no effect until a template names their role.
- Every user can add external credentials. Take away `tool/certledger:addexternal` from *Authenticated user* to turn this off.
- Use `issuing::start()` to issue credentials. It returns an `outcome` with the credential or the request. `ledger::issue()` refuses
  templates that need approval.
- `completion_rule::apply()` returns an `outcome` as well.
- The web service `tool_certledger_issue_credential` has two more optional parameters and returns `requestid`. It is 0 if the
  credential was issued. Otherwise `id` is 0 and `code` is empty: check this before you give a template stages.
- New actions in the ledger, all with `issueid` 0: `requested`, `approved`, `rejected`, `requesterased`, `externalaccepted`,
  `externalrejected` and `externaldeleted`. The entry `issued` can have `request`.
- A credential can have the claims `proctoringreference` and `proctoringhash`, so there can be more than two digests.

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
