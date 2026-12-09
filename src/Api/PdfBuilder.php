<?php

declare(strict_types=1);

namespace Sunnysideup\UserFormSealedEncryption\Api;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;
use SilverStripe\Model\List\SS_List;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\DataObject;

/**
 * Renders submitted form fields into a password protected PDF.
 *
 * PDF files have no concept of a "username": the only credentials are a
 * user password (needed to open the file) and an owner password (needed to
 * change the permissions / remove the protection).
 */
final class PdfBuilder
{
    private const string TEMPLATE = 'Sunnysideup\\UserFormSealedEncryption\\Pdf\\SubmittedFormPdf';

    /**
     * @param string        $title          Heading of the document.
     * @param string        $date           Shown under the heading.
     * @param SS_List       $fields         SubmittedFormField records.
     * @param string        $userPassword   Needed to open the PDF.
     * @param string        $ownerPassword  Needed to change the protection.
     * @param array<string> $permissions    Allowed actions: print, copy, modify, add.
     * @param string        $formLink       Optional absolute URL of the form, available in the template as $FormLink.
     *
     * @throws RuntimeException If no password is provided or rendering fails.
     */
    public static function build(
        string $title,
        string $date,
        SS_List $fields,
        string $userPassword,
        string $ownerPassword,
        array $permissions = ['print', 'copy'],
        string $formLink = ''
    ): string {
        if ($userPassword === '') {
            throw new RuntimeException('A PDF password is required.');
        }

        $dompdf = self::render_pdf(self::render_html($title, $date, $fields, $formLink));
        $dompdf->getCanvas()->get_cpdf()->setEncryption($userPassword, $ownerPassword, $permissions);

        $output = $dompdf->output();
        if (!is_string($output) || $output === '') {
            throw new RuntimeException('The PDF could not be generated.');
        }

        return $output;
    }

    /**
     * The same PDF as build(), but without password protection. For previews in the CMS only,
     * never for sending out.
     *
     * @throws RuntimeException If rendering fails.
     */
    public static function build_unprotected(
        string $title,
        string $date,
        SS_List $fields,
        string $formLink = ''
    ): string {
        $output = self::render_pdf(self::render_html($title, $date, $fields, $formLink))->output();
        if (!is_string($output) || $output === '') {
            throw new RuntimeException('The PDF could not be generated.');
        }

        return $output;
    }

    /**
     * The HTML that is turned into the PDF (the SubmittedFormPdf template).
     */
    public static function render_html(string $title, string $date, SS_List $fields, string $formLink = ''): string
    {
        return (string) ArrayData::create([
            'Title' => $title,
            'Date' => $date,
            'Fields' => $fields,
            'FormLink' => $formLink,
        ])->renderWith(self::TEMPLATE);
    }

    /**
     * Heading of the PDF for a form (page or block), with a fallback.
     */
    public static function title_for_form(?DataObject $form): string
    {
        return $form && $form->exists() && $form->Title ? (string) $form->Title : 'Form submission';
    }

    /**
     * Absolute URL of the page of a form, empty if it has none.
     */
    public static function link_for_form(?DataObject $form): string
    {
        return $form && $form->hasMethod('AbsoluteLink') ? (string) $form->AbsoluteLink() : '';
    }

    private static function render_pdf(string $html): Dompdf
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf;
    }
}
