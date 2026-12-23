# Security policy

## Supported versions

Security fixes are made for the latest release. CertLedger supports Moodle 4.5 LTS and later; see the README for the tested
versions.

## Reporting a vulnerability

Do not report security problems in public issues, discussions or pull requests. Use
[private vulnerability reporting](https://github.com/Fliega/moodle-tool_certledger/security/advisories/new) instead (**Security** tab, **Report a vulnerability**).

Include the plugin version, the Moodle version, the steps to reproduce the problem and the impact you see. Leave out
personal data, passwords and tokens.

## Scope

Forged credentials matter most for this plugin: if you can make the verification page confirm something that was not
issued, change a record without the integrity check noticing, or read personal details without permission, please report it
here.

## Process

1. Reports are acknowledged within 5 working days.
2. The problem is confirmed and fixed, and a new version is released.
3. The advisory is published after the fixed release is available (coordinated disclosure). Reporters are credited unless
   they prefer to stay anonymous.
