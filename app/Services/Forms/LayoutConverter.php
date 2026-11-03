<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Enums\FieldType;
use App\Enums\FormLayout;

/**
 * PHP port of the prototype's layoutToFields() (04_DATA_MODEL.md §5): turns a form's layout and
 * config into the flat list of record fields a client fills in — one record per entry. Shared by
 * HACCP and ISO forms; it reads only the layout and the (normalized) config, never a table.
 *
 * Select-like fields carry option *values* (`pass`, `fail` …): records store the value, not the text.
 *
 * @phpstan-type Text array{ar: string, en: string}
 * @phpstan-type Option array{value: string, ar: string, en: string}
 * @phpstan-type Field array{key: string, label: Text, type: string, required: bool, options?: list<Option>, unit?: string, section?: Text}
 */
class LayoutConverter
{
    /**
     * Arabic meta labels that duplicate the record's own date and are skipped (as in the prototype).
     */
    private const array SKIPPED_META = ['اليوم', 'التاريخ', 'الصفحة', 'الشهر'];

    /**
     * @param  array<string, mixed>  $config  a normalized config (FormConfigNormalizer)
     * @return list<Field>
     */
    public function fields(FormLayout $layout, array $config): array
    {
        return match ($layout) {
            FormLayout::EibLog => [$this->date($config, 'forms.fields.execution_date'), ...$this->mapFields($config['columns'] ?? [])],
            FormLayout::Simple => [$this->date($config), ...$this->mapFields($config['fields'] ?? [])],
            FormLayout::DatedGrid => $this->datedGrid($config),
            FormLayout::MatrixMonth => $this->matrixMonth($config),
            FormLayout::AuditSections => $this->auditSections($config),
            FormLayout::ReportEntry => $this->reportEntry($config),
            FormLayout::ReferenceTable => $this->referenceTable($config),
            FormLayout::TagCard => $this->tagCard($config),
            FormLayout::SiteMap => $this->siteMap($config),
            FormLayout::TrendReport => $this->trendReport($config),
        };
    }

    /**
     * Rows pre-filled for each client (reference tables only), keyed like the record fields.
     *
     * @param  array<string, mixed>  $config
     * @return list<array<string, string>>
     */
    public function seedRows(FormLayout $layout, array $config): array
    {
        if ($layout !== FormLayout::ReferenceTable) {
            return [];
        }

        $columnCount = count($config['columns'] ?? []);
        $rows = array_filter($config['rows'] ?? [], fn (array $row): bool => collect($row)->contains(fn (string $cell): bool => trim($cell) !== ''));

        return array_values(array_map(
            fn (array $row): array => collect(range(1, max(1, $columnCount)))->mapWithKeys(fn (int $i): array => ['r'.$i => (string) ($row[$i - 1] ?? '')])->all(),
            $rows,
        ));
    }

    /**
     * Fixed options of a pass/fail field.
     *
     * @return list<Option>
     */
    public static function passFailOptions(): array
    {
        return array_map(fn (string $value): array => ['value' => $value, ...FormText::trans('forms.results.'.$value)], ['pass', 'fail', 'na']);
    }

    /**
     * Fixed options of the EIB result column (pass / fail / not applicable / pending verification).
     *
     * @return list<Option>
     */
    public static function eibResultOptions(): array
    {
        return array_map(fn (string $value): array => ['value' => $value, ...FormText::trans('forms.results.'.$value)], ['pass', 'fail', 'na', 'pending']);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function datedGrid(array $config): array
    {
        $fields = [$this->date($config), ...$this->meta($config['metaFields'] ?? [])];

        if (($config['multiSection'] ?? false) && ($config['sections'] ?? []) !== []) {
            $fields[] = $this->field('section', FormText::trans('forms.fields.section'), 'select', true, $this->optionsFromTexts($config['sections'], 's'));
        }

        $columns = $config['columns'] ?? [];
        $isCheck = fn (array $column, string $label): bool => $column['type'] === FieldType::Check->value && trim($column['label']['ar']) === $label;
        $pass = collect($columns)->search(fn (array $column): bool => $isCheck($column, 'مطابق'));
        $fail = collect($columns)->search(fn (array $column): bool => $isCheck($column, 'غير مطابق'));

        foreach ($columns as $index => $column) {
            // A "compliant" + "non-compliant" check pair becomes one pass/fail result.
            if ($pass !== false && $fail !== false && ($index === $pass || $index === $fail)) {
                if ($index === $pass) {
                    $fields[] = $this->field('result', FormText::trans('forms.fields.check_result'), 'passfail', true, self::passFailOptions());
                }

                continue;
            }

            $type = FieldType::from($column['type']);
            $fields[] = $this->field($column['id'], $column['label'], $type->inputType(), in_array($type, [FieldType::Check, FieldType::Signature], true), $this->optionsFor($type, $column));
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function matrixMonth(array $config): array
    {
        $items = [];

        foreach ($config['categories'] ?? [] as $categoryIndex => $category) {
            foreach ($category['items'] ?? [] as $itemIndex => $item) {
                $items[] = ['value' => 'i'.($categoryIndex + 1).'_'.($itemIndex + 1), ...FormText::join($category['name'], $item)];
            }
        }

        return [
            $this->date($config),
            $this->field('item', FormText::trans('forms.fields.category_item'), 'select', true, $items),
            $this->field('done', FormText::trans('forms.fields.done'), 'passfail', true, self::passFailOptions()),
            $this->field('notes', FormText::trans('forms.fields.notes'), 'text', false),
            $this->field('by', FormText::trans('forms.fields.performed_by'), 'sign', false),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function auditSections(array $config): array
    {
        $fields = [$this->date($config), ...$this->meta($config['metaFields'] ?? [])];

        foreach ($config['sections'] ?? [] as $sectionIndex => $section) {
            foreach ($section['criteria'] ?? [] as $criterionIndex => $criterion) {
                $fields[] = [
                    ...$this->field('a'.($sectionIndex + 1).'_'.($criterionIndex + 1), $criterion, 'passfail', false, self::passFailOptions()),
                    'section' => $section['title'],
                ];
            }
        }

        $notesLabel = filled($config['notesLabel']['ar'] ?? null) ? $config['notesLabel'] : FormText::trans('forms.fields.notes_actions');

        return [
            ...$fields,
            $this->field('notes', $notesLabel, 'textarea', false),
            $this->field('by', FormText::trans('forms.fields.assessed_by'), 'sign', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function reportEntry(array $config): array
    {
        $fields = collect($config['fields'] ?? [])->contains('id', 'date') ? [] : [$this->date($config)];

        if ($config['hasTime'] ?? false) {
            $fields[] = $this->field('time', FormText::trans('forms.fields.time'), 'time', false);
        }

        $fields = [...$fields, ...$this->mapFields($config['fields'] ?? [])];

        if ($config['hasSignature'] ?? false) {
            $fields[] = $this->field('sign', FormText::trans('forms.fields.responsible_signature'), 'sign', true);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function referenceTable(array $config): array
    {
        return array_map(
            fn (array $column, int $index): array => $this->field('r'.($index + 1), $column, 'text', $index === 0),
            $config['columns'] ?? [],
            array_keys($config['columns'] ?? []),
        );
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function tagCard(array $config): array
    {
        $fixed = array_map(
            fn (array $label, int $index): array => $this->field('m_'.($index + 1), $label, 'text', true),
            $config['fixedFields'] ?? [],
            array_keys($config['fixedFields'] ?? []),
        );

        return [$this->date($config, 'forms.fields.visit_date'), ...$fixed, ...$this->mapFields($config['columns'] ?? [])];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function siteMap(array $config): array
    {
        $counts = array_map(
            fn (array $entry, int $index): array => $this->field('n'.($index + 1), FormText::join(FormText::trans('forms.fields.count'), $entry['label'], ': '), 'number', false),
            $config['legend'] ?? [],
            array_keys($config['legend'] ?? []),
        );

        return [
            $this->date($config, 'forms.fields.issue_date'),
            $this->field('rev', FormText::trans('forms.fields.revision'), 'text', true),
            $this->field('change', FormText::trans('forms.fields.revision_change'), 'textarea', false),
            $this->field('file', FormText::trans('forms.fields.map_reference'), 'text', false),
            ...$counts,
            $this->field('approver', FormText::trans('forms.fields.quality_approval'), 'sign', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<Field>
     */
    private function trendReport(array $config): array
    {
        $periods = ($config['periods'] ?? []) !== []
            ? $this->optionsFromTexts($config['periods'], 'p')
            : array_map(fn (string $value): array => ['value' => $value, ...FormText::trans('forms.periods.'.$value)], ['monthly', 'quarterly', 'annual']);

        $fields = [
            $this->date($config, 'forms.fields.report_date'),
            $this->field('period', FormText::trans('forms.fields.period_type'), 'select', true, $periods),
            $this->field('label', FormText::trans('forms.fields.period_label'), 'text', true),
        ];

        foreach ($config['areas'] ?? [] as $areaIndex => $area) {
            foreach ($config['pests'] ?? [] as $pestIndex => $pest) {
                $fields[] = $this->field('x'.($areaIndex + 1).'_'.($pestIndex + 1), FormText::join($area, $pest), 'number', false);
            }
        }

        return [
            ...$fields,
            $this->field('eval', FormText::trans('forms.fields.trend_evaluation'), 'textarea', false),
            $this->field('plan', FormText::trans('forms.fields.preventive_plan'), 'textarea', false),
            $this->field('by', FormText::trans('forms.fields.prepared_by'), 'sign', true),
        ];
    }

    /**
     * The record date, labelled by the form's own date label when it has one.
     *
     * @param  array<string, mixed>  $config
     * @return Field
     */
    private function date(array $config, string $defaultLabel = 'forms.fields.record_date'): array
    {
        $label = filled($config['dateLabel']['ar'] ?? null) ? $config['dateLabel'] : FormText::trans($defaultLabel);

        return $this->field('date', $label, 'date', true);
    }

    /**
     * @param  list<Text>  $labels
     * @return list<Field>
     */
    private function meta(array $labels): array
    {
        $kept = array_values(array_filter($labels, fn (array $label): bool => ! in_array(trim($label['ar']), self::SKIPPED_META, true)));

        return array_map(fn (array $label, int $index): array => $this->field('m_'.($index + 1), $label, 'text', true), $kept, array_keys($kept));
    }

    /**
     * Studio columns/fields → record fields.
     *
     * @param  list<array<string, mixed>>  $columns
     * @return list<Field>
     */
    private function mapFields(array $columns): array
    {
        return array_map(function (array $column): array {
            $type = FieldType::from($column['type']);
            $field = $this->field($column['id'], $column['label'], $type->inputType(), (bool) ($column['required'] ?? false), $this->optionsFor($type, $column));
            $unit = $type === FieldType::Temp ? '°C' : ($column['unit'] ?? '');

            return $unit !== '' ? [...$field, 'unit' => $unit] : $field;
        }, $columns);
    }

    /**
     * @param  array<string, mixed>  $column
     * @return list<Option>|null
     */
    private function optionsFor(FieldType $type, array $column): ?array
    {
        return match ($type) {
            FieldType::Select => ($column['options'] ?? []) !== [] ? $column['options'] : [['value' => 'other', ...FormText::trans('forms.fields.other')]],
            FieldType::Check => self::passFailOptions(),
            default => null,
        };
    }

    /**
     * @param  list<Text>  $texts
     * @return list<Option>
     */
    private function optionsFromTexts(array $texts, string $prefix): array
    {
        return array_map(fn (array $text, int $index): array => ['value' => $prefix.($index + 1), ...$text], $texts, array_keys($texts));
    }

    /**
     * @param  Text  $label
     * @param  list<Option>|null  $options
     * @return Field
     */
    private function field(string $key, array $label, string $type, bool $required, ?array $options = null): array
    {
        return [
            'key' => $key,
            'label' => ['ar' => (string) ($label['ar'] ?? ''), 'en' => (string) ($label['en'] ?? '')],
            'type' => $type,
            'required' => $required,
            ...($options !== null ? ['options' => $options] : []),
        ];
    }
}
