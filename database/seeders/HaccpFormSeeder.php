<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FieldType;
use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Services\Forms\FormConfigNormalizer;
use App\Services\Forms\FormText;
use App\Services\Forms\FormTranslator;
use App\Services\Forms\LayoutConverter;
use Illuminate\Database\Seeder;

/**
 * Seeds the 176 EIB PRP forms (22 programs × 8, `P01-F01` in Excel = `PRP-01-F01` here) from
 * data/eib_prp_forms.json, extracted from the approved EIB workbooks via the prototype. English
 * comes from data/eib_translations.csv (columns: ar,en) when a translator has filled it in;
 * untranslated text falls back to Arabic and is flagged in the studio.
 *
 * Also adds one draft example per other layout to PRP-01 so every layout can be previewed.
 * Idempotent: existing forms — including ones an admin edited or deleted — are left untouched.
 */
class HaccpFormSeeder extends Seeder
{
    private const string DATA = __DIR__.'/data/eib_prp_forms.json';

    private const string TRANSLATIONS = __DIR__.'/data/eib_translations.csv';

    /** @var array<string, string> Arabic → English */
    private array $translations = [];

    public function __construct(private readonly FormConfigNormalizer $normalizer) {}

    public function run(): void
    {
        $this->translations = FormTranslator::load(self::TRANSLATIONS);
        $data = json_decode((string) file_get_contents(self::DATA), true, flags: JSON_THROW_ON_ERROR);
        $programs = HaccpProgram::query()->get()->keyBy('code');

        foreach ($data['programs'] as $eibProgram => $library) {
            $program = $programs->get('PRP-'.substr($eibProgram, 1));

            if ($program === null) {
                continue;
            }

            foreach ($library['forms'] as $index => $form) {
                $this->seedEibForm($program, $eibProgram, $index + 1, $form, $library['acceptance']);
            }
        }

        if ($program = $programs->get('PRP-01')) {
            $this->seedLayoutExamples($program);
        }
    }

    /**
     * @param  array{title: string, columns: list<string>}  $form
     */
    private function seedEibForm(HaccpProgram $program, string $eibProgram, int $number, array $form, string $acceptance): void
    {
        $code = sprintf('%s-F%02d', $program->code, $number);

        if (HaccpForm::withTrashed()->where('code', $code)->exists()) {
            return;
        }

        $seen = [];
        $columns = [];

        foreach ($form['columns'] as $index => $label) {
            // The Excel "النتيجة" column is the inspection result, distinct from the EIB result column.
            $base = $label === 'النتيجة' ? 'نتيجة الفحص' : $label;
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $label = $seen[$base] > 1 ? $base.' ('.$seen[$base].')' : $base;

            $columns[] = ['id' => 'c'.($index + 1), 'label' => $this->text($label), 'type' => $this->columnType($label)->value, 'required' => $index === 0, 'options' => []];
        }

        $config = [
            'version' => '01',
            'rows' => 30,
            'dateLabel' => FormText::trans('forms.fields.execution_date'),
            'purpose' => $this->text($form['title']),
            'acceptance' => $this->text($acceptance),
            'note' => FormText::trans('forms.eib_note'),
            'columns' => [
                ...$columns,
                ['id' => 'evidence', 'label' => FormText::trans('forms.fields.evidence'), 'type' => FieldType::Text->value, 'required' => false, 'options' => []],
                ['id' => 'result', 'label' => FormText::trans('forms.fields.result'), 'type' => FieldType::Select->value, 'required' => true, 'options' => LayoutConverter::eibResultOptions()],
                ['id' => 'capa', 'label' => FormText::trans('forms.fields.capa'), 'type' => FieldType::Text->value, 'required' => false, 'options' => []],
            ],
        ];

        HaccpForm::create([
            'code' => $code,
            'eib_code' => sprintf('%s-F%02d', $eibProgram, $number),
            'program_id' => $program->id,
            'title' => $this->localized($form['title']),
            'status' => ProgramStatus::Active,
            'layout_type' => FormLayout::EibLog,
            'config' => $this->normalizer->normalize(FormLayout::EibLog, $config),
            'sort_order' => $number,
        ]);
    }

    /**
     * Port of the prototype's eibColType(): the column type follows the Arabic label.
     */
    private function columnType(string $label): FieldType
    {
        return match (true) {
            preg_match('/تاريخ/u', $label) && ! preg_match('/وقت/u', $label) => FieldType::Date,
            (bool) preg_match('/^(عدد|زمن|درجة|نسبة|الكمية|كمية|القراءة|قراءة)/u', $label) => FieldType::Number,
            (bool) preg_match('/توقيع/u', $label) => FieldType::Signature,
            default => FieldType::Text,
        };
    }

    /**
     * Draft examples of the other nine layouts (prototype PRP-01-F03…F08 and P-19 samples).
     */
    private function seedLayoutExamples(HaccpProgram $program): void
    {
        $t = fn (string ...$texts): array => array_map(fn (string $text): array => $this->text($text), $texts);
        $column = fn (string $id, string $label, FieldType $type, bool $required = true, array $options = []): array => [
            'id' => $id, 'label' => $this->text($label), 'type' => $type->value, 'required' => $required,
            'options' => array_map(fn (string $value, string $text): array => ['value' => $value, ...$this->text($text)], array_keys($options), $options),
        ];

        $examples = [
            ['قائمة فحص مكافحة الآفات', 'يومي أو أسبوعي', FormLayout::AuditSections, [
                'dateLabel' => $this->text('تاريخ التفتيش'), 'metaFields' => $t('اسم المفتش', 'القسم المفحوص'),
                'notesLabel' => $this->text('الملاحظات والإجراء المطلوب'),
                'sections' => [['title' => $this->text('العزل والحماية المنعية'), 'criteria' => $t(
                    'إحكام إغلاق الأبواب والنوافذ والستائر الهوائية', 'نظافة وتغطية فتحات الصرف الصحي',
                    'خلو مناطق القمامة والمخلفات من تجمعات الآفات', 'سلامة الستائر البلاستيكية وشبك حماية النوافذ',
                )]],
            ]],
            ['سجل استلام واستخدام المبيدات والكيماويات', 'عند كل استلام أو استخدام', FormLayout::ReportEntry, [
                'dateLabel' => $this->text('تاريخ الحركة'), 'hasTime' => false, 'hasSignature' => true, 'blankRows' => 10, 'fields' => [
                    $column('move', 'نوع الحركة', FieldType::Select, true, ['receive' => 'استلام للمخزن', 'use' => 'استخدام / رش']),
                    $column('trade', 'الاسم التجاري للمبيد', FieldType::Text),
                    $column('batch', 'رقم التشغيلة', FieldType::Text, false),
                    $column('qty', 'الكمية', FieldType::Number, false),
                    $column('area', 'المنطقة المستهدفة بالرش', FieldType::Text, false),
                ],
            ]],
            ['بطاقة المتابعة الميدانية على المصيدة', 'عند كل زيارة', FormLayout::TagCard, [
                'dateLabel' => $this->text('تاريخ الزيارة'), 'rows' => 12, 'fixedFields' => $t('رقم المصيدة', 'نوع المصيدة', 'المنطقة'),
                'columns' => [
                    $column('state', 'حالة المصيدة / الطعم', FieldType::Select, true, ['ok' => 'سليم', 'changed' => 'تم التغيير']),
                    $column('initials', 'الأحرف الأولى لتوقيع الفني', FieldType::Text),
                ],
            ]],
            ['تقرير زيارة شركة مكافحة الآفات الخارجية', 'بعد كل زيارة دورية', FormLayout::Simple, [
                'dateLabel' => $this->text('تاريخ الزيارة'), 'fields' => [
                    $column('company', 'اسم شركة المكافحة', FieldType::Text),
                    $column('visit_time', 'وقت الزيارة', FieldType::Time),
                    $column('traps', 'صيانة المصائد', FieldType::Select, true, ['done' => 'تم', 'not_done' => 'لم يتم', 'na' => 'لا ينطبق']),
                    $column('recs', 'التوصيات', FieldType::Textarea, false),
                    $column('photo', 'صورة', FieldType::Photo, false),
                    $column('ext_sign', 'توقيع فني الشركة الخارجية', FieldType::Signature),
                ],
            ]],
            ['خطة ورسم مواقع المصائد', 'يُحدّث سنوياً أو عند تعديل موقع مصيدة', FormLayout::SiteMap, [
                'legend' => [
                    ['shape' => 'triangle', 'color' => '#E11D48', 'label' => $this->text('طعم قوارض خارجي')],
                    ['shape' => 'circle', 'color' => '#0E86B4', 'label' => $this->text('مصيدة ضوئية داخلية')],
                    ['shape' => 'square', 'color' => '#0FA968', 'label' => $this->text('مصيدة لاصقة للقوارض')],
                    ['shape' => 'diamond', 'color' => '#C58B00', 'label' => $this->text('مصيدة حشرات زاحفة')],
                ],
            ]],
            ['سجل تحليل اتجاهات الآفات', 'شهري / ربع سنوي / سنوي', FormLayout::TrendReport, [
                'periods' => [], 'areas' => $t('منطقة الإنتاج', 'المخازن', 'المحيط الخارجي'), 'pests' => $t('ذباب', 'صراصير', 'قوارض'),
            ]],
            ['تفقد النظافة العامة ومكافحة الحشرات', 'يومي', FormLayout::DatedGrid, [
                'rowCount' => 31, 'multiSection' => false, 'sections' => [], 'metaFields' => $t('المنطقة'),
                'columns' => [
                    $column('doors', 'الأبواب', FieldType::Check), $column('floors', 'الأرض والجدران', FieldType::Check),
                    $column('traps', 'مصايد الحشرات', FieldType::Check), $column('by', 'القائم بالعمل', FieldType::Signature),
                ],
            ]],
            ['خطة النظافة والتعقيم الشهرية', 'شهري', FormLayout::MatrixMonth, [
                'categories' => [
                    ['name' => $this->text('العاملين'), 'items' => $t('النظافة الشخصية للعاملين', 'نظافة الأيدي', 'ارتداء غطاء الرأس')],
                    ['name' => $this->text('المخازن'), 'items' => $t('النظافة العامة', 'التنظيم داخل المخزن')],
                ],
            ]],
            ['توزيع مسؤولية نظافة الأقسام', 'ثابت', FormLayout::ReferenceTable, [
                'columns' => $t('الموقع', 'العامل المسؤول', 'التوقيت'),
                'rows' => [['صالة الإنتاج', 'عامل التشغيل لكل ماكينة', 'نهاية الشفت'], ['المختبرات', 'عمال النظافة', 'نهاية الشفت'], ['المستودعات', 'عمال النظافة', 'نهاية الشفت']],
            ]],
        ];

        foreach ($examples as [$title, $frequency, $layout, $config]) {
            if (HaccpForm::withTrashed()->where('program_id', $program->id)->where('title->ar', $title)->exists()) {
                continue;
            }

            HaccpForm::createInProgram($program, [
                'title' => $this->localized($title),
                'frequency' => $this->localized($frequency),
                'status' => ProgramStatus::Draft,
                'layout_type' => $layout,
                'config' => $this->normalizer->normalize($layout, $config),
            ]);
        }
    }

    /**
     * @return array{ar: string, en: string}
     */
    private function text(string $arabic): array
    {
        return FormText::make($arabic, $this->translations[$arabic] ?? '');
    }

    /**
     * A translatable model attribute (spatie keeps only filled locales).
     *
     * @return array<string, string>
     */
    private function localized(string $arabic): array
    {
        return array_filter($this->text($arabic));
    }
}
