<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Enums\FieldType;
use App\Enums\FormLayout;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates a studio-submitted config against its layout and rebuilds it from whitelisted keys
 * only, so no arbitrary JSON is ever stored. Every text becomes `{"ar","en"}` (Arabic required),
 * field ids and option values are kept stable (records are keyed by them) and generated when
 * missing, duplicated or clashing with the fixed record keys LayoutConverter adds.
 */
class FormConfigNormalizer
{
    public const int MAX_ITEMS = 40;

    public const int MAX_OPTIONS = 30;

    public const int MAX_TEXT = 255;

    public const int MAX_LONG_TEXT = 2000;

    /**
     * Record keys LayoutConverter adds itself; studio fields may not reuse them.
     */
    private const string RESERVED_IDS = '/^(date|time|sign|section|result|notes|by|item|done|rev|change|file|approver|period|label|eval|plan|m_\d+|a\d+_\d+|x\d+_\d+|n\d+|r\d+)$/';

    private const string ID_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/';

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function normalize(FormLayout $layout, mixed $config): array
    {
        $config = is_array($config) ? $config : [];

        Validator::make(['config' => $config], $this->prefixed($this->rules($layout)))->validate();

        return match ($layout) {
            FormLayout::EibLog => [
                'version' => mb_substr(trim((string) ($config['version'] ?? '01')), 0, 8) ?: '01',
                'rows' => $this->int($config, 'rows', 30, 1, 60),
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'purpose' => $this->text($config['purpose'] ?? null),
                'acceptance' => $this->text($config['acceptance'] ?? null),
                'note' => $this->text($config['note'] ?? null),
                'columns' => $this->columns($config['columns'], $layout),
            ],
            FormLayout::Simple => [
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'fields' => $this->columns($config['fields'], $layout),
            ],
            FormLayout::ReportEntry => [
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'hasTime' => (bool) ($config['hasTime'] ?? false),
                'hasSignature' => (bool) ($config['hasSignature'] ?? false),
                'blankRows' => $this->int($config, 'blankRows', 8, 1, 40),
                'fields' => $this->columns($config['fields'], $layout),
            ],
            FormLayout::DatedGrid => [
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'rowCount' => $this->int($config, 'rowCount', 31, 1, 62),
                'multiSection' => (bool) ($config['multiSection'] ?? false) && ($config['sections'] ?? []) !== [],
                'sections' => $this->texts($config['sections'] ?? []),
                'metaFields' => $this->texts($config['metaFields'] ?? []),
                'columns' => $this->columns($config['columns'], $layout),
            ],
            FormLayout::MatrixMonth => [
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'categories' => array_map(fn (array $category): array => [
                    'name' => $this->text($category['name']),
                    'items' => $this->texts($category['items']),
                ], array_values($config['categories'])),
            ],
            FormLayout::AuditSections => [
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'metaFields' => $this->texts($config['metaFields'] ?? []),
                'notesLabel' => $this->text($config['notesLabel'] ?? null),
                'sections' => array_map(fn (array $section): array => [
                    'title' => $this->text($section['title']),
                    'criteria' => $this->texts($section['criteria']),
                ], array_values($config['sections'])),
            ],
            FormLayout::ReferenceTable => [
                'columns' => $this->texts($config['columns']),
                'rows' => array_map(
                    fn (array $row): array => array_map(
                        fn (int $index): string => mb_substr(trim((string) ($row[$index] ?? '')), 0, self::MAX_TEXT),
                        array_keys($config['columns']),
                    ),
                    array_values($config['rows'] ?? []),
                ),
            ],
            FormLayout::TagCard => [
                'dateLabel' => $this->text($config['dateLabel'] ?? null),
                'rows' => $this->int($config, 'rows', 12, 1, 40),
                'fixedFields' => $this->texts($config['fixedFields'] ?? []),
                'columns' => $this->columns($config['columns'], $layout),
            ],
            FormLayout::SiteMap => [
                'legend' => array_map(fn (array $entry): array => [
                    'shape' => $entry['shape'],
                    'color' => strtoupper($entry['color']),
                    'label' => $this->text($entry['label']),
                ], array_values($config['legend'] ?? [])),
            ],
            FormLayout::TrendReport => [
                'periods' => $this->texts($config['periods'] ?? []),
                'areas' => $this->texts($config['areas']),
                'pests' => $this->texts($config['pests']),
            ],
        };
    }

    /**
     * An empty config of the layout, as a starting point in the studio.
     *
     * @return array<string, mixed>
     */
    public static function blank(FormLayout $layout): array
    {
        $column = ['id' => 'c1', 'label' => FormText::make(''), 'type' => FieldType::Text->value, 'required' => true, 'options' => []];

        return match ($layout) {
            FormLayout::EibLog => ['version' => '01', 'rows' => 30, 'dateLabel' => FormText::trans('forms.fields.execution_date'), 'purpose' => FormText::make(''), 'acceptance' => FormText::make(''), 'note' => FormText::make(''), 'columns' => [
                $column,
                ['id' => 'evidence', 'label' => FormText::trans('forms.fields.evidence'), 'type' => FieldType::Text->value, 'required' => false, 'options' => []],
                ['id' => 'result', 'label' => FormText::trans('forms.fields.result'), 'type' => FieldType::Select->value, 'required' => true, 'options' => LayoutConverter::eibResultOptions()],
                ['id' => 'capa', 'label' => FormText::trans('forms.fields.capa'), 'type' => FieldType::Text->value, 'required' => false, 'options' => []],
            ]],
            FormLayout::Simple => ['dateLabel' => FormText::make(''), 'fields' => [$column]],
            FormLayout::ReportEntry => ['dateLabel' => FormText::make(''), 'hasTime' => false, 'hasSignature' => true, 'blankRows' => 8, 'fields' => [$column]],
            FormLayout::DatedGrid => ['dateLabel' => FormText::make(''), 'rowCount' => 31, 'multiSection' => false, 'sections' => [], 'metaFields' => [], 'columns' => [$column]],
            FormLayout::MatrixMonth => ['dateLabel' => FormText::make(''), 'categories' => [['name' => FormText::make(''), 'items' => [FormText::make('')]]]],
            FormLayout::AuditSections => ['dateLabel' => FormText::make(''), 'metaFields' => [], 'notesLabel' => FormText::make(''), 'sections' => [['title' => FormText::make(''), 'criteria' => [FormText::make('')]]]],
            FormLayout::ReferenceTable => ['columns' => [FormText::make('')], 'rows' => [['']]],
            FormLayout::TagCard => ['dateLabel' => FormText::make(''), 'rows' => 12, 'fixedFields' => [FormText::make('')], 'columns' => [$column]],
            FormLayout::SiteMap => ['legend' => [['shape' => 'circle', 'color' => '#0E86B4', 'label' => FormText::make('')]]],
            FormLayout::TrendReport => ['periods' => [], 'areas' => [FormText::make('')], 'pests' => [FormText::make('')]],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(FormLayout $layout): array
    {
        $rules = match ($layout) {
            FormLayout::EibLog => [
                'version' => ['nullable', 'string', 'max:8'],
                'rows' => ['nullable', 'integer', 'min:1', 'max:60'],
                ...$this->textRules('dateLabel', false),
                ...$this->textRules('purpose', false, self::MAX_LONG_TEXT),
                ...$this->textRules('acceptance', false, self::MAX_LONG_TEXT),
                ...$this->textRules('note', false, self::MAX_LONG_TEXT),
                ...$this->columnRules('columns', $layout),
            ],
            FormLayout::Simple => [...$this->textRules('dateLabel', false), ...$this->columnRules('fields', $layout)],
            FormLayout::ReportEntry => [
                ...$this->textRules('dateLabel', false),
                'hasTime' => ['boolean'], 'hasSignature' => ['boolean'],
                'blankRows' => ['nullable', 'integer', 'min:1', 'max:40'],
                ...$this->columnRules('fields', $layout),
            ],
            FormLayout::DatedGrid => [
                ...$this->textRules('dateLabel', false),
                'rowCount' => ['nullable', 'integer', 'min:1', 'max:62'],
                'multiSection' => ['boolean'],
                ...$this->textListRules('sections', false),
                ...$this->textListRules('metaFields', false),
                ...$this->columnRules('columns', $layout),
            ],
            FormLayout::MatrixMonth => [
                ...$this->textRules('dateLabel', false),
                'categories' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
                ...$this->textRules('categories.*.name'),
                ...$this->textListRules('categories.*.items'),
            ],
            FormLayout::AuditSections => [
                ...$this->textRules('dateLabel', false),
                ...$this->textRules('notesLabel', false),
                ...$this->textListRules('metaFields', false),
                'sections' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
                ...$this->textRules('sections.*.title'),
                ...$this->textListRules('sections.*.criteria'),
            ],
            FormLayout::ReferenceTable => [
                ...$this->textListRules('columns', max: 20),
                'rows' => ['nullable', 'array', 'max:100'],
                'rows.*' => ['array', 'max:20'],
                'rows.*.*' => ['nullable', 'string', 'max:'.self::MAX_TEXT],
            ],
            FormLayout::TagCard => [
                ...$this->textRules('dateLabel', false),
                'rows' => ['nullable', 'integer', 'min:1', 'max:40'],
                ...$this->textListRules('fixedFields', false),
                ...$this->columnRules('columns', $layout),
            ],
            FormLayout::SiteMap => [
                'legend' => ['nullable', 'array', 'max:20'],
                'legend.*.shape' => ['required', Rule::in(['circle', 'square', 'triangle', 'diamond'])],
                'legend.*.color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                ...$this->textRules('legend.*.label'),
            ],
            FormLayout::TrendReport => [
                ...$this->textListRules('periods', false, 12),
                ...$this->textListRules('areas', max: 20),
                ...$this->textListRules('pests', max: 20),
            ],
        };

        return $rules;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function textRules(string $path, bool $required = true, int $max = self::MAX_TEXT): array
    {
        return [
            $path => [$required ? 'required' : 'nullable', 'array'],
            $path.'.ar' => [$required ? 'required' : 'nullable', 'string', 'max:'.$max],
            $path.'.en' => ['nullable', 'string', 'max:'.$max],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function textListRules(string $path, bool $required = true, int $max = self::MAX_ITEMS): array
    {
        return [
            $path => [$required ? 'required' : 'nullable', 'array', ...($required ? ['min:1'] : []), 'max:'.$max],
            ...$this->textRules($path.'.*'),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function columnRules(string $path, FormLayout $layout): array
    {
        return [
            $path => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            $path.'.*.id' => ['nullable', 'string', 'max:32'],
            ...$this->textRules($path.'.*.label'),
            $path.'.*.type' => ['required', Rule::in(array_map(fn (FieldType $type): string => $type->value, $layout->fieldTypes()))],
            $path.'.*.required' => ['nullable', 'boolean'],
            $path.'.*.unit' => ['nullable', 'string', 'max:16'],
            $path.'.*.options' => ['nullable', 'array', 'max:'.self::MAX_OPTIONS],
            $path.'.*.options.*.value' => ['nullable', 'string', 'max:32'],
            $path.'.*.options.*.ar' => ['required', 'string', 'max:'.self::MAX_TEXT],
            $path.'.*.options.*.en' => ['nullable', 'string', 'max:'.self::MAX_TEXT],
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function prefixed(array $rules): array
    {
        return ['config' => ['array'], ...collect($rules)->mapWithKeys(fn (mixed $rule, string $key): array => ['config.'.$key => $rule])->all()];
    }

    /**
     * @return array{ar: string, en: string}
     */
    private function text(mixed $text): array
    {
        $text = is_array($text) ? $text : [];

        return FormText::make(trim((string) ($text['ar'] ?? '')), trim((string) ($text['en'] ?? '')));
    }

    /**
     * @param  array<mixed>  $texts
     * @return list<array{ar: string, en: string}>
     */
    private function texts(array $texts): array
    {
        return array_values(array_map($this->text(...), $texts));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function int(array $config, string $key, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int) ($config[$key] ?? $default)));
    }

    /**
     * @param  array<mixed>  $columns
     * @return list<array{id: string, label: array{ar: string, en: string}, type: string, required: bool, options: list<array{value: string, ar: string, en: string}>, unit?: string}>
     */
    private function columns(array $columns, FormLayout $layout): array
    {
        $columns = array_values($columns);
        $ids = [];
        $used = [];

        // First keep every valid, unique existing id (records are keyed by them), then fill the gaps,
        // so adding a column never renames a later one.
        foreach ($columns as $index => $column) {
            $id = (string) ($column['id'] ?? '');
            // EIB logs keep their own result/evidence/capa columns; only the record date is added for them.
            $reserved = $layout === FormLayout::EibLog ? $id === 'date' : (bool) preg_match(self::RESERVED_IDS, $id);

            if (preg_match(self::ID_PATTERN, $id) && ! isset($used[$id]) && ! $reserved) {
                $ids[$index] = $id;
                $used[$id] = true;
            }
        }

        $normalized = [];

        foreach ($columns as $index => $column) {
            if (! isset($ids[$index])) {
                $ids[$index] = $this->freshId($used, $index + 1);
                $used[$ids[$index]] = true;
            }

            $id = $ids[$index];
            $type = FieldType::from($column['type']);
            $unit = trim((string) ($column['unit'] ?? ''));

            $normalized[] = [
                'id' => $id,
                'label' => $this->text($column['label']),
                'type' => $type->value,
                'required' => (bool) ($column['required'] ?? false),
                'options' => $type === FieldType::Select ? $this->options($column['options'] ?? []) : [],
                ...($unit !== '' ? ['unit' => $unit] : []),
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<mixed>  $options
     * @return list<array{value: string, ar: string, en: string}>
     */
    private function options(array $options): array
    {
        $options = array_values($options);
        $values = [];
        $used = [];

        // Same two passes as column ids: records store these values.
        foreach ($options as $index => $option) {
            $value = (string) ($option['value'] ?? '');

            if (preg_match('/^[a-z0-9_]{1,32}$/', $value) && ! isset($used[$value])) {
                $values[$index] = $value;
                $used[$value] = true;
            }
        }

        $normalized = [];

        foreach ($options as $index => $option) {
            if (! isset($values[$index])) {
                $number = $index + 1;

                while (isset($used['o'.$number])) {
                    $number++;
                }

                $values[$index] = 'o'.$number;
                $used[$values[$index]] = true;
            }

            $normalized[] = ['value' => $values[$index], ...$this->text($option)];
        }

        return $normalized;
    }

    /**
     * @param  array<string, true>  $used
     */
    private function freshId(array $used, int $number): string
    {
        while (isset($used['c'.$number]) || preg_match(self::RESERVED_IDS, 'c'.$number)) {
            $number++;
        }

        return 'c'.$number;
    }
}
