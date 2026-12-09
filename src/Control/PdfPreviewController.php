<?php

declare(strict_types=1);

namespace Sunnysideup\UserFormSealedEncryption\Control;

use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use SilverStripe\UserForms\Model\EditableFormField;
use SilverStripe\UserForms\Model\EditableFormField\EditableCheckbox;
use SilverStripe\UserForms\Model\EditableFormField\EditableCheckboxGroupField;
use SilverStripe\UserForms\Model\EditableFormField\EditableDateField;
use SilverStripe\UserForms\Model\EditableFormField\EditableEmailField;
use SilverStripe\UserForms\Model\EditableFormField\EditableFileField;
use SilverStripe\UserForms\Model\EditableFormField\EditableMultipleOptionField;
use SilverStripe\UserForms\Model\EditableFormField\EditableNumericField;
use SilverStripe\UserForms\Model\EditableFormField\EditableTextField;
use SilverStripe\UserForms\Model\Submission\SubmittedForm;
use Sunnysideup\UserFormSealedEncryption\Api\PdfBuilder;
use Sunnysideup\UserFormSealedEncryption\Api\SealedBox;

/**
 * CMS-only preview of the submission PDF, so the template (and its CSS) can be tweaked.
 *
 * The questions are always the real ones from the form. The answers are the stored ones where the server
 * can read them; otherwise (answers saved with the sealed box encryption, or no submission yet)
 * a sample answer is made up from the type of the question.
 *
 *   /admin/pdf-preview                    the PDF, from the latest submission with readable answers,
 *                                         or else the form of the latest submission with sample answers
 *   /admin/pdf-preview?submission=12      the PDF, from that submission
 *   /admin/pdf-preview?form=3             the PDF, from the latest readable submission of that form,
 *                                         or else with sample answers
 *   /admin/pdf-preview?form=3&formclass=X same, for a form of that class (ID alone can match two kinds of form)
 *   /admin/pdf-preview?sample=1           the PDF, with sample answers only
 *   /admin/pdf-preview?html=1             the same HTML in the browser (quick, but dompdf renders slightly differently)
 *   /admin/pdf-preview?download=1
 *   /admin/pdf-preview?repeat=3           repeats the fields to check the header / footer on later pages
 *
 * The PDF is made by PdfBuilder, the same code (template, dompdf options) as the PDF attached to emails,
 * minus the password protection. Override Pdf/SubmittedFormPdf.ss in your theme to change both.
 */
class PdfPreviewController extends Controller
{
    private const LATEST_SUBMISSIONS_TO_CHECK = 25;

    private static string $url_segment = 'admin/pdf-preview';

    private static array $allowed_actions = ['index'];

    /**
     * @param array<string, string|int> $query see the options in the class comment
     */
    public static function preview_link(array $query = []): string
    {
        $link = Controller::join_links(Director::baseURL(), (string) static::config()->get('url_segment'));

        return $query ? $link . '?' . http_build_query($query) : $link;
    }

    protected function init(): void
    {
        parent::init();
        if (!Permission::check('CMS_ACCESS_LeftAndMain')) {
            Security::permissionFailure($this);
        }
    }

    public function index(HTTPRequest $request): HTTPResponse
    {
        $submission = $this->findSubmission($request);
        if ($submission) {
            $form = $submission->Parent();
            $date = (string) $submission->dbObject('Created')->Nice();
            $fields = $this->submissionFields($submission);
        } else {
            $questions = $this->findQuestions($request);
            $form = $questions->first()->Parent();
            $date = 'Sample answers';
            $fields = $this->sampleAnswers($questions);
        }
        $title = PdfBuilder::title_for_form($form);
        $formLink = PdfBuilder::link_for_form($form);
        $fields = $this->repeat($fields, (int) $request->getVar('repeat'));

        $response = HTTPResponse::create();
        if ($request->getVar('html')) {
            return $response
                ->addHeader('Content-Type', 'text/html; charset=utf-8')
                ->setBody(PdfBuilder::render_html($title, $date, $fields, $formLink));
        }

        return $response
            ->addHeader('Content-Type', 'application/pdf')
            ->addHeader(
                'Content-Disposition',
                ($request->getVar('download') ? 'attachment' : 'inline') . '; filename="pdf-preview.pdf"'
            )
            ->setBody(PdfBuilder::build_unprotected($title, $date, $fields, $formLink));
    }

    private function findSubmission(HTTPRequest $request): ?SubmittedForm
    {
        if ($request->getVar('sample')) {
            return null;
        }

        $id = (int) $request->getVar('submission');
        if ($id) {
            $submission = SubmittedForm::get()->byID($id);
            if (!$submission || !$submission->canView()) {
                throw new HTTPResponse_Exception('Submission not found', 404);
            }

            return $submission;
        }

        foreach ($this->latestSubmissions($request)->limit(self::LATEST_SUBMISSIONS_TO_CHECK) as $submission) {
            if ($submission->canView() && $this->hasReadableValue($submission)) {
                return $submission;
            }
        }

        return null;
    }

    private function latestSubmissions(HTTPRequest $request): DataList
    {
        $list = SubmittedForm::get()->sort(['Created' => 'DESC', 'ID' => 'DESC']);
        $filter = $this->formFilter($request);

        return $filter ? $list->filter($filter) : $list;
    }

    /**
     * @return array<string, string|int>
     */
    private function formFilter(HTTPRequest $request): array
    {
        $formID = (int) $request->getVar('form');
        if (!$formID) {
            return [];
        }
        $filter = ['ParentID' => $formID];
        $formClass = (string) $request->getVar('formclass');
        if ($formClass !== '') {
            $filter['ParentClass'] = $formClass;
        }

        return $filter;
    }

    private function hasReadableValue(SubmittedForm $submission): bool
    {
        foreach ($submission->Values() as $field) {
            $value = (string) $field->Value;
            if ($value !== '' && !SealedBox::looks_sealed($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stored answers where readable, sample answers for the encrypted ones.
     */
    private function submissionFields(SubmittedForm $submission): ArrayList
    {
        $list = ArrayList::create();
        foreach ($submission->Values() as $field) {
            if (SealedBox::looks_sealed((string) $field->Value)) {
                $field = $this->row($field->Title, $field->Name, $this->sampleValue($field->getEditableField()));
            }
            $list->push($field);
        }

        return $list;
    }

    /**
     * The questions of the requested form, or of the form of the latest submission,
     * or of the form with the newest question.
     */
    private function findQuestions(HTTPRequest $request): ArrayList
    {
        $filter = $this->formFilter($request);
        if (!$filter) {
            $latest = $this->latestSubmissions($request)->first() ?? EditableFormField::get()->sort('ID', 'DESC')->first();
            if ($latest) {
                $filter = ['ParentID' => $latest->ParentID, 'ParentClass' => $latest->ParentClass];
            }
        }

        $fields = $filter
            ? EditableFormField::get()->filter($filter)->filterByCallback(fn (EditableFormField $field) => $field->showInReports())
            : ArrayList::create();
        if (!$fields->count()) {
            throw new HTTPResponse_Exception('No form with questions found', 404);
        }

        return $fields;
    }

    private function sampleAnswers(ArrayList $questions): ArrayList
    {
        $list = ArrayList::create();
        foreach ($questions as $question) {
            $list->push($this->row($question->Title, $question->Name, $this->sampleValue($question)));
        }

        return $list;
    }

    private function sampleValue(?EditableFormField $field): string
    {
        return match (true) {
            $field instanceof EditableMultipleOptionField => $this->sampleOptions($field),
            $field instanceof EditableCheckbox => 'Yes',
            $field instanceof EditableEmailField => 'name@example.com',
            $field instanceof EditableDateField => '20/10/2003',
            $field instanceof EditableNumericField => '3',
            $field instanceof EditableFileField => 'document.pdf',
            $field instanceof EditableTextField && $field->Rows > 1 => 'Sample answer over several words, long enough to show how a longer answer wraps onto more than one line in the PDF.',
            default => 'Sample answer',
        };
    }

    private function sampleOptions(EditableMultipleOptionField $field): string
    {
        // a checkbox group can have several answers, the others one
        $titles = $field->Options()->limit($field instanceof EditableCheckboxGroupField ? 2 : 1)->column('Title');

        return implode(', ', $titles) ?: 'Sample answer';
    }

    private function row(?string $title, ?string $name, string $value): ArrayData
    {
        return ArrayData::create(['Title' => $title, 'Name' => $name, 'FormattedValue' => $value]);
    }

    private function repeat(ArrayList $fields, int $times): ArrayList
    {
        if ($times < 2) {
            return $fields;
        }
        $list = ArrayList::create();
        for ($i = 0; $i < $times; $i++) {
            $list->merge($fields);
        }

        return $list;
    }
}
