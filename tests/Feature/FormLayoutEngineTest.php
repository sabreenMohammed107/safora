<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\FormLayout;
use App\Models\HaccpForm;
use App\Services\Forms\FormConfigNormalizer;
use App\Services\Forms\LayoutConverter;
use Database\Seeders\HaccpFormSeeder;
use Database\Seeders\HaccpProgramSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The shared form engine: EIB seeding, config normalization (the studio's trust boundary) and
 * the layout → record fields conversion for all ten layouts.
 */
class FormLayoutEngineTest extends TestCase
{
    use RefreshDatabase;

    private function normalizer(): FormConfigNormalizer
    {
        return app(FormConfigNormalizer::class);
    }

    public function test_seeder_loads_the_176_eib_forms_and_one_example_of_every_other_layout_idempotently(): void
    {
        $this->seed([HaccpProgramSeeder::class, HaccpFormSeeder::class]);
        $this->seed(HaccpFormSeeder::class);

        $this->assertSame(176, HaccpForm::whereNotNull('eib_code')->where('layout_type', FormLayout::EibLog)->count());
        $this->assertSame(count(FormLayout::cases()), HaccpForm::distinct()->count('layout_type'));

        $form = HaccpForm::where('code', 'PRP-12-F01')->firstOrFail();
        $this->assertSame('P12-F01', $form->eib_code);
        $this->assertSame('فحص استلام المواد الغذائية', $form->getTranslation('title', 'ar'));

        $fields = collect($form->fields())->keyBy('key');
        $this->assertSame('date', $form->fields()[0]['key']);
        $this->assertSame(['pass', 'fail', 'na', 'pending'], array_column($fields['result']['options'], 'value'));
        $this->assertSame(['date', 'c1', 'c2', 'c3', 'c4', 'c5', 'c6', 'c7', 'c8', 'evidence', 'result', 'capa'], $fields->keys()->all());
    }

    public function test_seeder_infers_column_types_and_renames_the_excel_result_column(): void
    {
        $this->seed([HaccpProgramSeeder::class, HaccpFormSeeder::class]);

        // P20-F01: "تاريخ الإنتاج" is a date, "الكمية المنتجة" a number.
        $columns = collect(HaccpForm::where('code', 'PRP-20-F01')->first()->config['columns'])->keyBy('id');
        $this->assertSame('date', $columns['c3']['type']);
        $this->assertSame('number', $columns['c4']['type']);

        // P04-F02's 5th Excel column is "النتيجة", kept apart from the EIB result column.
        $columns = collect(HaccpForm::where('code', 'PRP-04-F02')->first()->config['columns'])->keyBy('id');
        $this->assertSame('نتيجة الفحص', $columns['c5']['label']['ar']);
        $this->assertSame('النتيجة', $columns['result']['label']['ar']);
    }

    public function test_seeded_eib_forms_carry_the_english_glossary(): void
    {
        $this->seed([HaccpProgramSeeder::class, HaccpFormSeeder::class]);

        $form = HaccpForm::where('code', 'PRP-01-F01')->firstOrFail();
        $columns = collect($form->config['columns'])->keyBy('id');

        $this->assertSame('Trap map and monitoring points', $form->getTranslation('title', 'en'));
        $this->assertSame('Trap no.', $columns['c1']['label']['en']);
        $this->assertStringStartsWith('Food handling areas free', $form->config['acceptance']['en']);
        $this->assertSame('Inspection result', collect(HaccpForm::where('code', 'PRP-04-F02')->first()->config['columns'])->firstWhere('id', 'c5')['label']['en']);
    }

    public function test_translate_command_fills_only_missing_english(): void
    {
        $this->seed([HaccpProgramSeeder::class, HaccpFormSeeder::class]);

        $form = HaccpForm::where('code', 'PRP-01-F01')->firstOrFail();
        $config = $form->config;
        $config['columns'][0]['label']['en'] = '';
        $config['columns'][1]['label']['en'] = 'Kind of trap (admin wording)';
        $form->update(['config' => $config, 'title' => ['ar' => $form->getTranslation('title', 'ar')]]);

        $this->artisan('haccp:forms:translate')->assertSuccessful();

        $form->refresh();
        $this->assertSame('Trap map and monitoring points', $form->getTranslation('title', 'en'));
        $this->assertSame('Trap no.', $form->config['columns'][0]['label']['en']);
        $this->assertSame('Kind of trap (admin wording)', $form->config['columns'][1]['label']['en']);

        $this->artisan('haccp:forms:translate', ['--glossary' => base_path('missing.csv')])->assertFailed();
    }

    public function test_normalizer_whitelists_keys_and_requires_arabic_labels(): void
    {
        $config = $this->normalizer()->normalize(FormLayout::Simple, [
            'dateLabel' => ['ar' => 'التاريخ', 'en' => 'Date', 'evil' => '<script>'],
            'fields' => [['id' => 'a', 'label' => ['ar' => 'اسم'], 'type' => 'text', 'onclick' => 'x']],
            'injected' => ['anything'],
        ]);

        $this->assertSame(['dateLabel', 'fields'], array_keys($config));
        $this->assertSame(['ar' => 'التاريخ', 'en' => 'Date'], $config['dateLabel']);
        $this->assertSame(['id', 'label', 'type', 'required', 'options'], array_keys($config['fields'][0]));

        $this->expectException(ValidationException::class);
        $this->normalizer()->normalize(FormLayout::Simple, ['fields' => [['label' => ['en' => 'Name only'], 'type' => 'text']]]);
    }

    public function test_normalizer_rejects_field_types_the_layout_does_not_allow(): void
    {
        $this->expectException(ValidationException::class);

        $this->normalizer()->normalize(FormLayout::DatedGrid, ['rowCount' => 31, 'columns' => [['label' => ['ar' => 'صورة'], 'type' => 'photo']]]);
    }

    public function test_existing_ids_and_option_values_stay_stable_and_clashing_ones_are_replaced(): void
    {
        $config = $this->normalizer()->normalize(FormLayout::ReportEntry, ['fields' => [
            ['id' => '', 'label' => ['ar' => 'جديد'], 'type' => 'text'],
            ['id' => 'c1', 'label' => ['ar' => 'موجود'], 'type' => 'select', 'options' => [['value' => '', 'ar' => 'أ'], ['value' => 'o1', 'ar' => 'ب']]],
            ['id' => 'date', 'label' => ['ar' => 'محجوز'], 'type' => 'text'],
            ['id' => 'c1', 'label' => ['ar' => 'مكرر'], 'type' => 'text'],
        ]]);

        $this->assertSame(['c2', 'c1', 'c3', 'c4'], array_column($config['fields'], 'id'));
        $this->assertSame(['o2', 'o1'], array_column($config['fields'][1]['options'], 'value'));
    }

    /**
     * @return array<string, array{FormLayout}>
     */
    public static function layouts(): array
    {
        return collect(FormLayout::cases())->mapWithKeys(fn (FormLayout $layout): array => [$layout->value => [$layout]])->all();
    }

    #[DataProvider('layouts')]
    public function test_every_layout_converts_to_record_fields_with_unique_keys(FormLayout $layout): void
    {
        $fields = app(LayoutConverter::class)->fields($layout, FormConfigNormalizer::blank($layout));

        $this->assertNotEmpty($fields);
        $keys = array_column($fields, 'key');
        $this->assertSame($keys, array_unique($keys));

        foreach ($fields as $field) {
            $this->assertContains($field['type'], ['text', 'number', 'date', 'time', 'textarea', 'select', 'passfail', 'sign']);
            $this->assertArrayHasKey('ar', $field['label']);
        }
    }

    public function test_dated_grid_merges_a_compliant_pair_into_one_result_and_reference_rows_are_seeded(): void
    {
        $converter = app(LayoutConverter::class);
        $grid = $this->normalizer()->normalize(FormLayout::DatedGrid, ['rowCount' => 31, 'metaFields' => [['ar' => 'التاريخ'], ['ar' => 'الخط']], 'columns' => [
            ['id' => 'ok', 'label' => ['ar' => 'مطابق'], 'type' => 'check'],
            ['id' => 'nok', 'label' => ['ar' => 'غير مطابق'], 'type' => 'check'],
            ['id' => 'sig', 'label' => ['ar' => 'التوقيع'], 'type' => 'signature'],
        ]]);

        $this->assertSame(['date', 'm_1', 'result', 'sig'], array_column($converter->fields(FormLayout::DatedGrid, $grid), 'key'));

        $table = $this->normalizer()->normalize(FormLayout::ReferenceTable, ['columns' => [['ar' => 'الموقع'], ['ar' => 'المسؤول']], 'rows' => [['المخزن', 'أحمد'], ['', ''], ['المختبر']]]);

        $this->assertSame([['r1' => 'المخزن', 'r2' => 'أحمد'], ['r1' => 'المختبر', 'r2' => '']], $converter->seedRows(FormLayout::ReferenceTable, $table));
    }
}
