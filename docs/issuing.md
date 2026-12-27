# Issuing and renewing credentials

Reference for the ways to issue a credential, approval, expiry, renewal, fees, credits, legal hold and external
credentials.

## Ways to issue

To issue by hand, create a template, then issue a credential to a user. The page that opens is the public one; its
address can be shared.

**Automatically:** choose the courses in the template. Whoever completes all of them gets the credential the next time
cron runs. People who had already completed all of them before the courses were chosen get nothing; use a file for them.
After a revocation or expiry, all courses have to be completed again for a new credential. See [Expiry and
renewal](#expiry-and-renewal).

**From a file:** *Issue from a file* takes a CSV file whose first line names the columns. One of them has to be
`username`, `email` or `idnumber`. The columns `proctoringreference` and `proctoringhash` are optional. A preview shows
which rows cannot be used before anything is issued. A file has at most 5000 people.

**Learners** find *My credentials* on their profile page.

Issuing by web service is described in [Integrations](integrations.md#issuing-by-web-service).

## Approval

Choose the roles under *Approval stage* in a template. A credential is then requested instead of issued, whichever way
it comes about, and people with these roles have to approve it in this order. The last approval issues it. One refusal
ends the request.

- A role counts if someone has it for the whole site, in a course category, or in one of the *Courses to complete*. In a
  course, the person has to be enrolled. If the course has separate groups, the person needs a common group with the
  recipient there, unless the role may access all groups.
- If nobody can approve a stage, the request waits under *Approvals, All requests* until someone gets the role or the
  group. The page of the request says so. Accounts that are suspended or cannot log in do not count.
- Nobody can approve their own credential, one they asked for, or two stages of the same credential. This also applies
  to administrators, who need the role as well.
- Only roles with the capability `tool/certledger:approve` can be chosen.
- Approvers find *Approvals* on their profile page. Once a day, they get a message if something waits for them; the time
  can be changed under *Scheduled tasks*.
- Approvals count for the version of the template they were given for. If the template or its design changes, approval
  of the waiting credentials starts again.
- Each decision is in the ledger with the user id of the approver. The internal note is not, so that it can be erased.

After a refusal, courses have to be completed again before another request is made automatically.

## Expiry and renewal

Holders get a message 60, 30 and 7 days before a credential expires, and when it has expired. The days can be changed in
the settings. The messages are sent once a day by the task *Messages on expiry, and renewal of credentials*. The status
itself does not depend on cron.

Under *Expiry and renewal*, a template has three more fields:

- **Grace period:** for some days after the expiry, the credential is shown as *In grace period*. Like the expiry, this
  is fixed on the day of issue. Signed files contain only the expiry.
- **Renewal before expiry:** from then on, a new credential can be issued in any of the usual ways while the old one is
  still valid. The new one is valid from its day of issue; the old one stays as it is.
- **Reset courses for renewal:** off by default, because it **deletes data of the learner** when renewal begins.

Moodle lets a learner complete a course only once. With the reset, the learner can do so again:

| Deleted, for this learner only | Kept |
| --- | --- |
| Attempts, submissions and answers in activities that count towards completion or have a grade | Contributions to forums, glossaries, databases, wikis, workshops and chats |
| All grades in the course (the grade history stays) | Enrolment and groups |
| Completion of the activities and of the course | Exceptions such as more time in a quiz |

- This uses the way in which each activity deletes data for privacy requests. Activities without that keep their data.
- A post in a forum counts again at once if completion depends on the number of posts. The same goes for conditions such
  as a date that has passed. Do not let the completion of the course depend on these alone.
- It also affects other templates with the same courses. If a course was already reset since a credential was issued, it
  is not reset again for that one.
- Nothing is deleted while a new credential waits for approval, or while any credential of the learner is under legal
  hold.
- Learners get a message in advance only if one of the messages before the expiry is sent earlier than renewal begins.

## Paid renewal

With a *Fee for renewal* in a template, holders pay on the page *My credentials* for the next credential. The first one
is free. This needs a payment account with a gateway, which administrators set up under *Site administration > General >
Payments*.

- **Without courses in the template,** the new credential is issued as soon as the payment has arrived. If the template
  needs approval, it is requested then. This is possible from the beginning of the renewal period until the credential
  or its grace period ends.
- **With courses,** the holder has to complete them again and to pay, in any order.
- The holder pays the fee that the template has on that day.
- Staff can always issue a credential without a payment, for example after a transfer to a bank account.

*Payments for renewals* lists all payments. A payment *waits* if something is still missing, such as courses, approval
or quota; it is used for the next credential. *Not needed, refund* means that there was nothing left to pay for, for
example because two windows were open. The plugin cannot send money back: do that with the payment service, then choose
*Mark as refunded*.

## Credits by year

*Credits by year* adds up the credits of all learners. They count in the year of issue, also after the expiry, but not
after a revocation. Learners see their own credits under *My credentials*. For professional bodies with another year,
the first month can be chosen in the settings. Credentials from other issuers do not count, as they have no credits.

The download has one line for each credential issued in the year, including expired, revoked and erased ones: name on
the day of issue, ID number, credential, credits, dates, status and code. Records that do not match the ledger are
marked. Each download is in the logs of Moodle. The formats are those of the site, such as CSV and Excel.

## Legal hold

If data must be kept, for example because of a dispute, choose *Place legal hold* in the list of credentials. Until it
ends:

- privacy requests do not erase the credential, its PDF file and the approval behind it. This is made up for when the
  hold ends;
- no course of this person is reset for a renewal.

It does not stop other parts of Moodle from deleting data, such as the deletion of a course or a privacy request that
also covers quiz attempts. A credential under legal hold can be revoked. Beginning and end are in the ledger; the
internal note is not.

## European frameworks

Under *European frameworks* in a template, enter skills or occupations with their address (*concept URI*) from the [ESCO
portal](https://esco.ec.europa.eu/) and their name, and choose the level in the European Qualifications Framework. They
are frozen in the credential, shown on the public page, and part of Open Badges (`alignment`) and SD-JWT files. The
plugin does not check with ESCO whether address and name belong together.

## Credentials from other issuers

Learners add a certificate with its file (PDF, PNG or JPEG) under *My credentials*. Staff compare the details with the
file under *External credentials* and accept or reject it. After that, details and file cannot be changed without the
check of the ledger noticing. Learners can delete a certificate unless it was accepted.

These credentials are not issued by the site. They have no public page, and *Accepted* says only that someone has
compared them.

## Proctoring

A credential can carry the id of a supervised session in another system and the SHA-256 of its report. Both are entered
when the credential is issued. Staff see them in the ledger and approvers in the request; the public does not. They are
stored like the name, so erasure deletes them. No recordings or biometric data are stored.
