<?php

declare(strict_types=1);

namespace Sunnysideup\UserFormSealedEncryption\Extensions;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use Sunnysideup\UserFormSealedEncryption\Control\PdfPreviewController;

/**
 * Adds the PDF preview links for this form to the Recipients tab of the form in the CMS.
 *
 * @property \DNADesign\ElementalUserForms\Model\ElementForm|\SilverStripe\UserForms\Model\UserDefinedForm|PdfPreviewFormExtension $owner
 */
class PdfPreviewFormExtension extends Extension
{
    private const LINKS = [
        'PDF from the latest submission' => [],
        'PDF with sample answers' => ['sample' => 1],
        'PDF as web page (quick check)' => ['html' => 1],
        'PDF with the fields repeated (check header and footer on later pages)' => ['repeat' => 3],
    ];

    public function updateCMSFields(FieldList $fields): void
    {
        $owner = $this->getOwner();
        if (!$owner->exists() || !$fields->fieldByName('Root.Recipients')) {
            return;
        }

        $items = '';
        foreach (self::LINKS as $title => $query) {
            $link = PdfPreviewController::preview_link(['form' => $owner->ID, 'formclass' => $owner->ClassName] + $query);
            $items .= sprintf('<li><a href="%s" target="_blank" rel="noopener">%s</a></li>', htmlspecialchars($link), htmlspecialchars($title));
        }

        $fields->addFieldToTab(
            'Root.Recipients',
            LiteralField::create('PdfPreviewLinks', '<div class="form-group field"><h3>PDF preview</h3><ul>' . $items . '</ul></div>'),
            'EmailRecipients'
        );
    }
}
