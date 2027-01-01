# Tenants

Reference for issuing credentials in the name of other organisations, with their own domain and quota.

## Overview

A tenant is an organisation in whose name the site issues credentials. Add it under *Tenants* and choose it as *Issuer*
in a template. By default, only administrators can manage tenants.

- **Name and website** are part of the credential, its PDF file and its signed files. Credentials already issued keep
  them.
- **Logo and colour** are shown on the verification page. For PDF files, add the logo to the design of the template.
- *Credits by year* and its download can be limited to one issuer.

Tenants do not separate access: staff with the capabilities of the plugin see the credentials of all tenants. Signed
files are signed with the keys of the site for all tenants.

## Domain

Links to credentials, including the QR code in PDF files, can use a domain of the tenant. Moodle answers at one address
only, so the domain has to redirect to it. For example with nginx, together with a certificate for the domain:

```
server {
    listen 443 ssl;
    server_name certificates.example.com;
    return 301 https://moodle.example.com$request_uri;
}
```

If Moodle is in a subfolder, add the folder before `$request_uri`. The address in the browser changes to that of the
site. When the tenant is saved, the site opens `/admin/tool/certledger/issuer.php` at the domain and accepts it only if
that leads back to the site.

The server also has to trust the certificate of the domain and of the site. This is not the case with a self-signed
certificate, or if the web server leaves out the certificates in between. For a certificate authority of your own, or a
test site, set `curl.cainfo` in the `php.ini` of the web server to a file that holds the usual authorities and yours.
Visitors without this authority still get a warning.

PDF files never change. If the redirect stops working, the QR codes in them stop working too, and whoever owns the
domain decides where they lead. Keep the domain for as long as the credentials matter.

## Quota

Under *Quota*, a tenant can be limited to prepaid credentials. Each credential issued uses up one, in the same step in
which it is issued. This includes renewals. A revocation does not give it back. If none are left:

| Way to issue | What happens |
| --- | --- |
| By hand, by web service | There is a message, and nothing is issued |
| From a file | The preview warns; rows without quota are left out and listed |
| Completed courses | The credential waits. This is tried again every hour, and once a day for renewals |
| Last approval | There is a message, and the request keeps waiting |

Changes of the quota and each deduction are in the ledger, and the check of the ledger compares them with the balance.
The quota limits only templates of the tenant: whoever can manage templates can also choose another issuer.
