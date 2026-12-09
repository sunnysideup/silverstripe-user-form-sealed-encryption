# User Defined Forms Sealed Encryption

[![Build Status](https://travis-ci.org/sunnysideup/silverstripe-user-form-sealed-encryption.svg?branch=master)](https://travis-ci.org/sunnysideup/silverstripe-user-form-sealed-encryption)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/sunnysideup/silverstripe-user-form-sealed-encryption/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/sunnysideup/silverstripe-user-form-sealed-encryption/?branch=master)
[![codecov.io](https://codecov.io/github/sunnysideup/silverstripe-user-form-sealed-encryption/coverage.svg?branch=master)](https://codecov.io/github/sunnysideup/silverstripe-user-form-sealed-encryption?branch=master)

[![Latest Stable Version](https://poser.pugx.org/sunnysideup/user-form-sealed-encryption/version)](https://packagist.org/packages/sunnysideup/user-form-sealed-encryption)
[![License](https://poser.pugx.org/sunnysideup/user-form-sealed-encryption/license)](https://packagist.org/packages/sunnysideup/user-form-sealed-encryption)
[![Monthly Downloads](https://poser.pugx.org/sunnysideup/user-form-sealed-encryption/d/monthly)](https://packagist.org/packages/sunnysideup/user-form-sealed-encryption)

## TL;DR

1. generate the `A` and `B` keys, locally, from the comand line: `vendor/bin/sake tasks:generate-sealed-box-keys`

2. save the `A key` on the server, in the `.env` file: `SS_SEALED_BOX_PUBLIC_KEY`

3. save the `B key` in a very, very secure place NOT on the server.

4. submissions will now be saved encrypted, with NO way to encrypt them without the `B key`.

5. You can use the config below to add exceptions.

### config

You can customise the encryption like this:

```yml
Sunnysideup\UserFormSealedEncryption\Extensions\SubmittedFormFieldExtension:
  no_encryption_at_all: true
  # emails contain readable values; only the database copy is encrypted
  encrypt_after_email: true
  fields_to_encrypt:
    - FieldNameA
  fields_not_to_encrypt:
    - FieldNameB
  field_types_to_encrypt:
    FooBar\ClassA
  field_types_not_to_encrypt:
    FooBar\ClassB
```

### password protected PDF for emails

Instead of putting the submitted data in the body of the recipient emails,
the data can be sent as a password protected PDF attachment.
The email body then only contains the message set in the CMS plus a note that the PDF is attached.

Requires `dompdf/dompdf`.

1. add a password to the `.env` file (this switches the feature on):

```
SS_USER_FORM_PDF_PASSWORD="..."
# optional, if left empty a random one is used for each PDF
SS_USER_FORM_PDF_OWNER_PASSWORD="..."
```

2. share the password with the recipients through a different channel than email.

PDF files have no "username", there is only a password to open the file (user password)
and one to change its protection (owner password).

Recipients that have "hide form data" ticked do not get a PDF.
If the PDF can not be created, the data is left out of the email (and an error is logged)
rather than sent unprotected.

```yml
SilverStripe\UserForms\Control\UserDefinedFormController:
  no_pdf_at_all: true
  pdf_permissions: [print, copy]
```

The PDF template (`Pdf/SubmittedFormPdf.ss`, override it in your theme) has `$Title` (form title), `$Date`,
`$FormLink` (absolute URL of the form page, can be empty) and `$Fields`.

#### previewing the PDF in the CMS

No setup needed (no password or key either). Every form (page or block) has a "PDF preview" list of links
on its Recipients tab, and anyone with CMS access can go to `/admin/pdf-preview` directly:

| link | shows |
| --- | --- |
| `/admin/pdf-preview` | the latest submission with readable answers, else the form of the latest submission with sample answers |
| `?submission=12` | the PDF of that submission |
| `?form=3&formclass=Some\Form\Class` | the latest readable submission of that form, else sample answers (the ID alone can match two kinds of form) |
| `?sample=1` | sample answers only |
| `?html=1` | the HTML in the browser (quick, but dompdf renders slightly differently) |
| `?download=1` | download instead of showing in the browser |
| `?repeat=3` | repeats the answers, to check a header / footer on later pages |

The questions are always the real ones. Answers that are sealed (encrypted) can not be read by the server,
so a sample answer is made up from the type of the question.
The preview is made by `PdfBuilder` (the same template, fonts and dompdf options as the emailed PDF,
just without the password), so what you see is what recipients get.
The route can be moved by changing the `Director` rule and `PdfPreviewController.url_segment`.

Note: the encryption used by dompdf is RC4, which is dated.
It stops casual access (e.g. someone reading the email on the wire or in a mailbox) but should not be
considered as strong as the sealed box encryption used for the database.

### to encrypt

To decrypt you can use the `decryptor/index.html` file included in this module.

## Requirements

See [composer.json](composer.json) for details.

### Suggested modules

See [composer.json](composer.json) for details.

## Installation

```shell
composer require sunnysideup/user-form-sealed-encryption
```

### Configuration

In the `_config` folder you will find the `user-form-sealed-encryption.yml.example`
file that shows options for the configuration of this module.

We recommend that you:

1. copy these `user-form-sealed-encryption.yml.example` files into your
   `app/_config` folder (where available - otherwise search for `private static $` in the module to see what can be configured)
2. remove the .example extension,
3. delete the lines you do not care about, and
4. adjust the configurations that you would like to use.

## Contributing

We welcome any contributions.
See [CONTRIBUTING.md](CONTRIBUTING.md) for more details.

## Paid assistance

You can pay us to create an improved / adapted version of this module for your own projects.
Please contact us if you like to find out more: [www.sunnysideup.co.nz](https://www.sunnysideup.co.nz).
For example, we can write tests for this module.

## Author

Sunny Side Up Ltd.

## Looking for Silverstripe Modules?

To find other modules, please visit [ssmods.com](https://ssmods.com/).
