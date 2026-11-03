<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Enums\FieldType;
use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;

/**
 * The two standard forms offered when an admin adds a program (01_ADMIN.md §A, prototype
 * haccpDefaultForms): a verification checklist built from the program's review questions and a
 * nonconformity & correction log. Created as drafts so the admin reviews them before clients see them.
 */
class StandardForms
{
    public function __construct(private readonly FormConfigNormalizer $normalizer) {}

    /**
     * @return list<HaccpForm>
     */
    public function createFor(HaccpProgram $program): array
    {
        $checks = fn (string $locale): array => $program->checkList($locale);
        $criteria = collect($checks('ar'))->map(fn (string $ar, int $index): array => FormText::make($ar, $checks('en')[$index] ?? ''))->all();
        $recordName = fn (string $locale): string => (string) ($program->getTranslation('record_name', $locale, false) ?: $program->getTranslation('name', $locale, false));

        $field = fn (string $id, string $key, bool $required = false): array => [
            'id' => $id, 'label' => FormText::trans('forms.standard.'.$key), 'type' => FieldType::Text->value, 'required' => $required, 'options' => [],
        ];

        return [
            HaccpForm::createInProgram($program, [
                'title' => array_filter([
                    'ar' => __('forms.standard.checklist_title', ['record' => $recordName('ar')], 'ar'),
                    'en' => filled($recordName('en')) ? __('forms.standard.checklist_title', ['record' => $recordName('en')], 'en') : '',
                ]),
                'frequency' => $program->getTranslations('frequency'),
                'status' => ProgramStatus::Draft,
                'layout_type' => FormLayout::AuditSections,
                'config' => $this->normalizer->normalize(FormLayout::AuditSections, [
                    'metaFields' => [FormText::trans('forms.standard.location'), FormText::trans('forms.standard.reference')],
                    'sections' => [[
                        'title' => FormText::trans('forms.standard.program_criteria'),
                        'criteria' => $criteria !== [] ? $criteria : [FormText::trans('forms.standard.program_criteria')],
                    ]],
                ]),
            ]),
            HaccpForm::createInProgram($program, [
                'title' => FormText::trans('forms.standard.nonconformity_title'),
                'frequency' => FormText::trans('forms.standard.on_occurrence'),
                'status' => ProgramStatus::Draft,
                'layout_type' => FormLayout::ReportEntry,
                'config' => $this->normalizer->normalize(FormLayout::ReportEntry, [
                    'hasTime' => false, 'hasSignature' => true, 'blankRows' => 6,
                    'fields' => [
                        $field('location', 'location'), $field('deviation', 'deviation', true), $field('affected', 'affected'),
                        $field('correction', 'correction'), $field('root_cause', 'root_cause'), $field('corrective', 'corrective'),
                    ],
                ]),
            ]),
        ];
    }
}
