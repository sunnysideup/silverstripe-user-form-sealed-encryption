<?php

declare(strict_types=1);

namespace Sunnysideup\UserFormSealedEncryption\Api;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;
use SilverStripe\Model\List\SS_List;
use SilverStripe\Model\ArrayData;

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

        $html = ArrayData::create([
            'Title' => $title,
            'Date' => $date,
            'Fields' => $fields,
            'FormLink' => $formLink,
        ])->renderWith(self::TEMPLATE);

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml((string) $html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        $dompdf->getCanvas()->get_cpdf()->setEncryption($userPassword, $ownerPassword, $permissions);

        $output = $dompdf->output();
        if (!is_string($output) || $output === '') {
            throw new RuntimeException('The PDF could not be generated.');
        }

        return $output;
    }
}
