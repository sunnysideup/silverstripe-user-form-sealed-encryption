<?php

namespace Sunnysideup\UserFormSealedEncryption\Extensions;

use Psr\Log\LoggerInterface;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\UserForms\Control\UserDefinedFormController;
use SilverStripe\UserForms\Model\Recipient\EmailRecipient;
use Sunnysideup\UserFormSealedEncryption\Api\PdfBuilder;
use Throwable;

/**
 * Puts the submitted form data of recipient emails into a password protected PDF
 * instead of into the body of the email.
 *
 * Turned on by setting SS_USER_FORM_PDF_PASSWORD in the .env file.
 * Optionally, set SS_USER_FORM_PDF_OWNER_PASSWORD, too.
 *
 * @property UserDefinedFormController|UserFormControllerPdfExtension $owner
 */
class UserFormControllerPdfExtension extends Extension
{
    /**
     * Set to true to switch the PDF off, even if a password is set.
     */
    private static bool $no_pdf_at_all = false;

    /**
     * What the person with the user password may do: print, copy, modify, add.
     */
    private static array $pdf_permissions = ['print', 'copy'];

    /**
     * Called by UserDefinedFormController::process() just before an email is sent.
     */
    public function updateEmail(Email $email, EmailRecipient $recipient, array &$emailData): void
    {
        $userPassword = (string) Environment::getEnv('SS_USER_FORM_PDF_PASSWORD');
        if ($userPassword === '' || $this->getOwner()->config()->get('no_pdf_at_all')) {
            return;
        }
        if (!empty($emailData['HideFormData']) || empty($emailData['Fields'])) {
            return;
        }

        $submittedForm = $emailData['SubmittedForm'] ?? null;
        $parent = $submittedForm?->Parent();
        $title = $parent && $parent->exists() && $parent->Title ? (string) $parent->Title : 'Form submission';
        $submissionID = $submittedForm ? (int) $submittedForm->ID : 0;

        // never fall back to the user password: it would give the reader owner rights
        $ownerPassword = (string) Environment::getEnv('SS_USER_FORM_PDF_OWNER_PASSWORD')
            ?: bin2hex(random_bytes(16));

        try {
            $pdf = PdfBuilder::build(
                $title,
                DBDatetime::now()->Nice(),
                $emailData['Fields'],
                $userPassword,
                $ownerPassword,
                (array) $this->getOwner()->config()->get('pdf_permissions'),
                $parent && $parent->hasMethod('AbsoluteLink') ? (string) $parent->AbsoluteLink() : ''
            );
        } catch (Throwable $throwable) {
            // fail closed: the data must not end up unprotected in the email
            Injector::inst()->get(LoggerInterface::class)->error($throwable);
            $this->hideFormData($email, $emailData);

            return;
        }

        $email->addAttachmentFromData(
            $pdf,
            'submission' . ($submissionID ? '-' . $submissionID : '') . '.pdf',
            'application/pdf'
        );
        $this->hideFormData(
            $email,
            $emailData,
            _t(
                self::class . '.PDF_ATTACHED',
                'The submission is attached as a password protected PDF.'
            )
        );
    }

    /**
     * Stops the form data from being added to the body of the (plain or html) email.
     */
    private function hideFormData(Email $email, array &$emailData, string $note = ''): void
    {
        $emailData['HideFormData'] = true;
        $email->addData('HideFormData', true);
        if ($note !== '') {
            $body = trim((string) ($emailData['Body'] ?? ''));
            $body .= ($body !== '' ? '<br /><br />' : '') . htmlspecialchars($note);
            $emailData['Body'] = $body;
            $email->addData('Body', $body);
        }
    }
}
