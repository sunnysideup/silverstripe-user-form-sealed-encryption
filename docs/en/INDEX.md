# tl;dr

1. generate the `A` and `B` keys, locally, from the comand line: `vendor/bin/sake tasks:generate-sealed-box-keys`

2. save the `A key` on the server, in the `.env` file: `SS_SEALED_BOX_PUBLIC_KEY`

3. save the `B key` in a very, very secure place NOT on the server.

4. submissions will now be saved encrypted, with NO way to encrypt them without the `B key`.

5. You can use the config below to add exceptions.

## config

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

## password protected PDF for emails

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

Note: the encryption used by dompdf is RC4, which is dated.
It stops casual access (e.g. someone reading the email on the wire or in a mailbox) but should not be
considered as strong as the sealed box encryption used for the database.

## to encrypt

To decrypt you can use the `decryptor/index.html` file included in this module.
