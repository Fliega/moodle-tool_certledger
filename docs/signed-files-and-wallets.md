# Signed files and wallets

Reference for Open Badges 3.0 and SD-JWT files, signing keys, addresses for verifiers, and wallets.

## Signed files

An administrator creates the keys under *Signing keys*. From then on, learners find *Signed files for wallets and
verifiers* at each valid credential under *My credentials*:

| File | Signature | Contains the name |
| --- | --- | --- |
| Open Badge 3.0 (JSON) | Ed25519, `eddsa-jcs-2022` | Yes |
| Open Badge 3.0 (JWT) | RS256 | Yes |
| SD-JWT (`dc+sd-jwt`) | Ed25519 | Only if the learner chooses it; the same goes for the user id |

Files are made when they are downloaded and are not stored. They are not bound to a device or wallet: whoever has a file
can show it. See [Wallets](#wallets) for credentials that are. Some badge services accept only Ed25519 signatures of the
kind `eddsa-rdfc-2022`; use the JWT there.

**Keys.** Replace them from time to time: older files stay valid. Withdraw a key only if someone else may know it,
because everything signed with it becomes invalid. Private keys are encrypted with the key in the folder `secret` of the
Moodle data.

**The address of the site is its identity.** It is part of every file, so files become useless if the address changes.
The site should use https.

**Addresses for verifiers**, all under `/admin/tool/certledger/` and open to everyone, even if public verification is
off:

| Address | Content |
| --- | --- |
| `issuer.php` | Issuer and public keys (Controlled Identifier Document) |
| `issuer.php?view=jwks` | Public keys as JSON Web Key Set |
| `issuer.php?view=metadata` | Issuer metadata for SD-JWT |
| `status.php?list=0` | Revoked credentials, W3C Bitstring Status List |
| `status.php?list=0&format=jwt` | Revoked credentials, IETF Token Status List |

The lists contain only bits at random positions, no codes and no names. Verifiers may keep them for five minutes.

Some SD-JWT verifiers look for the metadata at a fixed place that a plugin cannot provide. For a site at the root of its
domain, add this to Apache:

```
RewriteRule ^/\.well-known/jwt-vc-issuer/admin/tool/certledger/issuer\.php$ /admin/tool/certledger/issuer.php?view=metadata [PT]
```

## Wallets

Learners find *Add to a wallet* at each credential under *My credentials* that is valid or in its grace period, once at
least one of the three kinds is set up in the settings under *Wallets*. *Signing keys* shows whether the files and
certificates work.

A wallet has a copy of the credential. If the credential is revoked, renewed or erased later, passes in Apple Wallet and
Google Wallet do not change. The QR code on them leads to the public check, which always shows the current status; check
that, not the pass.

**Apple Wallet** needs a membership in the Apple Developer Program:

1. Create a *Pass Type ID* and a certificate for it. Export certificate and key as a `.p12` file.
2. Put the file on the server, outside of the web folder. Do the same with the intermediate certificate *Worldwide
   Developer Relations* that has issued this certificate, unless it is part of the `.p12` file.
3. Enter paths and password in the settings. The certificate is valid for about a year; *Signing keys* warns 30 days
   before its end.

**Google Wallet** needs an issuer account in the Google Pay & Wallet Console:

1. Create a service account in Google Cloud with a key (JSON), turn on the Google Wallet API, and invite the account in
   the console.
2. Put the file with the key on the server, outside of the web folder. Enter its path and the issuer ID in the settings.

Google shows passes only to test accounts until it has approved the issuer account. Name and details of the credential
go to Google when the learner presses the button.

**Digital identity wallets** get an SD-JWT by OpenID for Verifiable Credential Issuance 1.0. The learner scans a QR code
and enters a PIN; both work once and for ten minutes. In contrast to a file to download, the credential is bound to a
key of the wallet, and the wallet asks each time whether to show the name. This needs https, a signing key of the kind
ES256 (sites with older keys choose *Replace keys* once), and two addresses that a plugin cannot provide. For a site at
the root of its domain, add this to Apache:

```
RewriteRule ^/\.well-known/openid-credential-issuer/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=credentials [PT]
RewriteRule ^/\.well-known/oauth-authorization-server/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=authorization [PT]
```

or this to nginx:

```
rewrite ^/\.well-known/openid-credential-issuer/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=credentials last;
rewrite ^/\.well-known/oauth-authorization-server/admin/tool/certledger/oid4vci\.php$ /admin/tool/certledger/oid4vci.php?action=authorization last;
```

*Test the addresses* under *Signing keys* opens both and, like a wallet, accepts only a certificate that it trusts. With a
certificate authority of your own, the test needs `curl.cainfo` in the `php.ini` of the web server, and each phone has to
know the authority too. If wallets get as far as the PIN and then fail, the web server may
keep the header `Authorization` from PHP; Apache with PHP-FPM needs `CGIPassAuth On`. Wallets that accept only issuers
with a certificate from a trust list, as planned for official documents in the European Union, will refuse these
credentials.
