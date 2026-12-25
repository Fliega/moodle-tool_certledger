# Listing for the Moodle plugins directory

## Name

CertLedger: certificates and digital credentials

## Short summary

Certificate management for Moodle 4.5 to 5.3: issue PDF certificates and Open Badges 3.0 after course completion, with QR code verification, expiry dates, renewal, approval steps and a tamper-evident audit log.

## Description

### Is this certificate real, and does it still count?

Three years after a safety training, an employer calls and asks about a certificate. The course has been changed since, the template looks different, and the person who issued it has left. Training providers and universities need an answer that does not depend on memory.

CertLedger manages credentials for the whole Moodle site. Each one keeps the template, design and course grades of the day it was issued. Each action is written to a ledger in which every entry contains the hash of the one before. If somebody changes a record directly in the database, the nightly check reports it.

### Ways to issue

- Automatically, when a learner has completed one or several courses
- By hand, or for up to 5000 people from a CSV file
- By web service from another system

A template can require approval by one or more roles. Nobody can approve their own credential. PDF files are designed in the browser in A4, Letter or card size and carry a QR code.

### Checking a certificate

Anyone with the code or QR code opens a public page that shows whether the credential is valid, in its grace period, expired or revoked. No login is needed. A PDF file can also be uploaded there and compared with the issued one.

By default, this page shows the name of the holder to everyone who has the code. You can require a PIN that the holder passes on, hide the name, or turn public verification off.

### For learners

Learners find My credentials on their profile page, with the PDF file, a link to share and a button for LinkedIn. They get a message 60, 30 and 7 days before a credential expires. They can also add certificates from other issuers, which staff then review. Open Badges 3.0 files are available, and Apple Wallet, Google Wallet and digital identity wallets can be set up.

### Expiry, renewal and audits

Credentials can have an expiry date, a grace period and a period for renewal, on request with a fee through the payment gateways of Moodle. Credits such as CEU or CPD are added up by year. For an audit, staff can download a ZIP file with the credentials and the ledger of a period, which can be checked without access to the site.

### Roles and rights

With the default roles, managers create templates, issue, revoke and see all credentials. Teachers can approve if a template names their role. Learners see their own credentials. Tenants, connections to other systems and signing keys are reserved for site administrators until they give these rights to a role.

### Privacy

The plugin stores the name and user id of holders, their PDF files, grades on the day of issue, and who issued, approved or revoked a credential. Names are kept apart from the ledger. After an erasure through the Moodle Privacy API, the credential can still be checked, but without the name. A legal hold can delay an erasure. The user ids of staff stay in the ledger, because its entries cannot change.

Nothing is sent to other systems until you set up a connection, print service, payment, wallet or time stamp service, or a learner uses the LinkedIn button. The LinkedIn button is on by default and can be turned off. The documentation lists the data for each function.

### Suite

- `tool_certledger`: this plugin, issues, stores and verifies all credentials. Mandatory, and it also works alone.
- `mod_certledger`: activity that shows a credential inside a course and lets other activities depend on it. Optional.

### First credential

1. Install the plugin and make sure that cron runs. Automatic issuing and messages depend on it.
2. Open Site administration > Plugins > Admin tools > Credential ledger > Settings and decide who may see names.
3. Create a template under Credential templates, and choose Design to change the PDF file.
4. Choose the courses that lead to the credential, or issue the first one by hand.

### Please read before installing

- Uninstalling the plugin deletes all credentials.
- People who completed the courses before you chose them in the template get nothing automatically. Use a CSV file for them.
- Someone with full access to the database could rewrite the whole ledger. Only a time stamp or a copy of the last hash outside Moodle shows that.
- Tenants give credentials another name, logo and domain, but staff see the credentials of all tenants.
- The option to reset courses for renewal deletes the learner's data in these courses. It is off by default.
- Passes in Apple Wallet and Google Wallet do not change after a revocation.
- PDF signatures need a certificate of your organisation.

## Tags

certificate, digital credentials, Open Badges, certificate verification, QR code, CPD, compliance training, recertification

## Links

- Source code: https://github.com/Fliega/moodle-tool_certledger
- Documentation: https://github.com/Fliega/moodle-tool_certledger#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_certledger/issues
