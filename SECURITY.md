# Security policy

## Supported versions

| Version | Supported |
| --- | --- |
| 0.11.x | Yes |

CertLedger runs on Moodle 4.5 LTS and later.

## Reporting a problem

Please don't open a public issue for security problems. Report them privately through
[GitHub security advisories](https://github.com/Fliega/moodle-tool_certledger/security/advisories/new)
(the **Security** tab, then **Report a vulnerability**).

Include what you found, the Moodle and plugin versions, and the steps to reproduce it.

Forged credentials matter most for this plugin: if you can make the verification page confirm something that was not
issued, change a record without the integrity check noticing, or read personal details without permission, please report it
here.

## What happens next

- You get an acknowledgement within 5 working days.
- The problem is confirmed, fixed and released as a new version.
- The advisory is published after the fixed release is out (coordinated disclosure). You are credited in the release
  notes unless you'd rather stay anonymous.
