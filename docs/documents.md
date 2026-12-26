# Documents and signatures

Reference for the design of PDF files, the programs that create them, their signatures and the public check of a file.

## Designing documents

*Design* in the list of templates opens the studio. Elements can be moved with the mouse, with the arrow keys or by
entering numbers. Texts can contain fields such as `{recipient}`; a text that is too long for its area gets a smaller
font. For logos, signatures and backgrounds, add PNG or JPEG files under *Images* and save; then they can be chosen in
the studio. A background image is stretched to the whole page.

*Preview PDF* shows the real file. A new design applies to credentials issued from then on. Files are made in the
default language and time zone of the site.

Each credential has one file, which is made once. For a print shop, *Print file* in the list of credentials gives the
same page with 3 mm bleed and crop marks. It is in RGB, is not stored, and its hash is not in the ledger.

## PDF renderers

TCPDF, which is part of Moodle, needs no setup. Its fonts do not contain Chinese, Japanese or Korean, the scripts
of India such as Tamil, or emoji. Names in these show as boxes. For them, install Chromium (or Google Chrome) or
WeasyPrint together with the fonts, and choose the program in the settings.

- The program runs on the web server and on the server that runs cron. It gets one file that contains everything.
- Chromium runs with its sandbox, which some containers do not allow. Then use WeasyPrint.
- If the program fails, no file is made and cron tries again. The plugin does not switch to TCPDF, because a file is
  final.
- Print files made this way have crop marks, but no TrimBox and BleedBox.

## Signature of PDF files

With a certificate, programs such as Adobe Acrobat show who issued a PDF file and warn about changes. Choose the way
under *Settings*; *Signing keys* shows the state of the certificate and has a button to test it. Files made from then on
are signed.

- **.p12 file:** key, certificate and the certificates of the authorities above in one file, RSA or elliptic curve. Keep
  it outside of the web folder. Its password is stored encrypted. OpenSSL 3 cannot open some old files; export them
  again with AES.
- **Program:** for a key in an HSM or a cloud service. The program gets data on its input and writes the signature to
  its output: SHA-256 with RSA (PKCS #1 v1.5) or with ECDSA (DER). It gets no arguments and has 30 seconds. For example:

  ```
  #!/bin/sh
  exec pkcs11-tool --module /usr/lib/hsm.so --pin env:HSM_PIN --id 01 --sign --mechanism SHA256-RSA-PKCS
  ```

- **Time stamp:** a service as in RFC 3161 confirms when a file was signed, so the signature can still be checked after
  the certificate has expired. The service gets only a hash. It is also used for the
  [ledger](verification.md#time-stamps-for-the-ledger).

The signature follows PAdES, level B-B, or B-T with a time stamp. It certifies the document, which means that no changes
are allowed. If key, certificate or time stamp do not work, no file is made and cron tries again. Renew the certificate
in time.

Whether Acrobat trusts the certificate depends on who issued it; only certificates from the *Adobe Approved Trust List*
are trusted everywhere. Previews and print files are not signed.

## Checking a PDF file

`/admin/tool/certledger/scan.php` compares a file (up to 20 MB) with the ledger. It is open to everyone if public
verification is on. Files are not stored.

| Result | Meaning |
| --- | --- |
| Exactly the file that was issued | Its SHA-256 is in the ledger. The page also shows whether the credential is still valid |
| Not the file that was issued | It starts with an issued file, but something was added |
| Not issued here, or changed | There is no such file in the ledger. This includes scans, printouts and files saved again |

For signatures, the page shows whether the signed part was changed, and whether this site has used the certificate. It
does not check whether other certificates, or the authority of a time stamp, deserve trust. It cannot check RSA-PSS,
signatures with SHA-1, or signatures larger than 256 KB.
