# Privacy

Reference for the personal data that CertLedger stores, what erasure deletes, and what is sent to other systems.

## Stored data

The plugin stores the name and user id of each recipient, the PDF file with the name, and who issued, revoked or erased
a credential. It also stores requests with the decisions and notes of approvers, references to proctoring sessions,
course grades on the day of issue, and the details and files of external credentials. Erasure deletes name, user id, PIN
and PDF file of the recipient, the notes, references and grades, and all external credentials. Under legal hold, this
waits until the hold has ended. Signed files that the recipient has downloaded are out of reach. The log keeps the user
ids of the staff who acted, because its entries cannot change.

## Verification page

The verification page shows the name of the recipient to anyone who has the code. This can be turned off or tied to a
PIN in the settings, and public verification can be turned off.

The authority for time stamps, if there is one, gets a hash of the signature or of the last entry of the ledger. Alerts
can name a member of staff; an erasure of that person deletes them. Binders that staff have downloaded are out of reach
of an erasure. PDF files that someone checks are not stored.

## Data sent to other systems

Connections, if there are any, send data to other systems. Webhooks contain code, name and dates of the credential with
user ID and ID number of the recipient, and name and email address only if this is switched on. Files for regulators
contain name and ID number. After an erasure, these systems are told, but they have to delete their data themselves. The
list of messages to other systems has no personal details; it is part of the data a person can export.

Payments are stored by the payment subsystem of Moodle and the gateway; the plugin stores only which credential they
were for. A print service gets name, postal address and the credential itself. The site deletes the address when the
copy was shipped or the order cancelled, and after 90 days at the latest. An erasure deletes orders and payments, also
in Moodle's payment subsystem. The payment service has its own records; records needed for accounting have to be kept
there.

Wallets get data only when the learner chooses this: Google gets name, issuer, dates and code of the credential; a
digital identity wallet also gets the user id; a pass for Apple Wallet goes to the device of the learner. Passes and
credentials in wallets, and lists for smartcards that staff have downloaded, are out of reach of an erasure. Offers to
wallets are deleted when they were used, or a day after they have expired.

The LinkedIn button sends name, dates and code of a credential to LinkedIn, but only when the learner opens it. It can
be turned off in the settings.
