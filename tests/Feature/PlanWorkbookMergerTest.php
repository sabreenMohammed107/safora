<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Haccp\PlanWorkbookMerger;
use RuntimeException;
use Tests\TestCase;

class PlanWorkbookMergerTest extends TestCase
{
    private const string SOURCE = 'New_Plans_Test';

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function reference(): array
    {
        return [
            'products.json' => [
                ['code' => 'PRD-0001', 'batch_code' => 'CAK', 'name_ar' => 'كيك', 'sector' => 'SEC-05', 'activity' => 'خبز وتعبئة', 'storage' => 'DRY', 'recall_example' => 'تلوث'],
            ],
            'stages.json' => [
                ['code' => 'P001-S01', 'product' => 'PRD-0001', 'sequence' => 1, 'name_ar' => 'استلام', 'next' => null, 'conditional' => false],
            ],
            'general_hazards.json' => [
                ['code' => 'LH-05', 'type' => 'B', 'name_ar' => 'نمو ميكروبي بسبب سوء الزمن/الحرارة', 'saudi_codes' => ['HZ-B-001']],
                ['code' => 'LH-20', 'type' => 'P', 'name_ar' => 'معدن/حجر/زجاج أو جسم غريب', 'saudi_codes' => []],
            ],
            'stage_hazards.json' => [
                ['stage' => 'P001-S01', 'hazard' => 'LH-05', 'severity' => 3, 'likelihood' => 2, 'control_measure' => '', 'plan_class' => 'PRP', 'justification' => '', 'ccp_candidate' => false],
            ],
            'critical_limits.json' => [
                ['code' => '001-LC-0040-0', 'card' => '001-LC-0040', 'option' => 0, 'stage' => 'P001-S01', 'hazard' => 'LH-05', 'operator' => '', 'limit_text' => '', 'is_default' => false],
            ],
        ];
    }

    /**
     * @return array<string, list<array<string, string>>>
     */
    private function sheets(): array
    {
        $stage = fn (string $id, string $product, int $seq, string $name, string $next): array => [
            'stage_id' => $id, 'product_id' => $product, 'seq' => (string) $seq, 'stage_name' => $name, 'next_stage_id' => $next, 'is_conditional' => 'لا',
        ];
        $hazard = fn (string $stageId, string $hazardId, string $s, string $l, string $class, string $measure = ''): array => [
            'stage_id' => $stageId, 'hazard_id' => $hazardId, 'S' => $s, 'L' => $l, 'control_class' => $class,
            'control_measure' => $measure, 'justification' => '', 'ccp_candidate' => $class === 'CCP' ? 'نعم' : 'لا',
        ];
        $limit = fn (string $id, string $stageId, string $hazardId, string $text, string $operator = '', string $value = '', string $record = ''): array => [
            'limit_id' => $id, 'stage_id' => $stageId, 'hazard_id' => $hazardId, 'control_class' => 'CCP', 'option_label' => 'من ملف العميل',
            'parameter' => 'Temperature', 'operator' => $operator, 'target_value' => $value, 'value2' => '', 'unit' => $operator !== '' ? '°C' : '',
            'time_operator' => '', 'time_value' => '', 'time_unit' => '', 'deviation_rule' => '', 'operating_limit' => '',
            'limit_text_ar' => $text, 'source' => 'ملف العميل', 'monitoring' => 'كل دفعة', 'responsible' => '', 'correction' => '', 'verification' => '', 'record_code' => $record,
        ];

        return [
            '01_products' => [
                ['product_id' => 'N001', 'product_name' => 'Chocolate Cake', 'sector_id' => 'SEC-05', 'storage_type' => 'CHILLED', 'old_seed_product_ids' => '001'],
                ['product_id' => 'N002', 'product_name' => 'نسخة مكررة', 'sector_id' => 'SEC-05', 'storage_type' => 'DRY', 'old_seed_product_ids' => ''],
                ['product_id' => 'N003', 'product_name' => 'مياه', 'sector_id' => '', 'storage_type' => '', 'old_seed_product_ids' => ''],
            ],
            '02_stages' => [
                $stage('PN001-S01', 'N001', 1, 'استلام', 'PN001-S02'),
                $stage('PN001-S02', 'N001', 2, 'الخطورة', 'PN001-S03'),
                $stage('PN001-S03', 'N001', 3, 'خبز', 'PN001-S04'),
                $stage('PN001-S04', 'N001', 4, 'تبريد', ''),
                $stage('PN002-S01', 'N002', 1, 'استلام', ''),
                $stage('PN003-S01', 'N003', 1, 'تعبئة', ''),
            ],
            '03_hazard_library' => [
                ['hazard_id' => 'LH-05', 'type_code' => 'B', 'hazard_ar' => 'نمو ميكروبي بسبب سوء الزمن/الحرارة', 'saudi_hazard_codes_suggested' => 'HZ-B-001'],
                ['hazard_id' => 'LH-050', 'type_code' => 'P', 'hazard_ar' => 'جسم غريب.', 'saudi_hazard_codes_suggested' => ''],
                ['hazard_id' => 'LH-051', 'type_code' => 'B', 'hazard_ar' => 'بقاء الممرضات بعد الخبز', 'saudi_hazard_codes_suggested' => ''],
                ['hazard_id' => 'LH-052', 'type_code' => 'B', 'hazard_ar' => 'بقاء الممرضات بعد الخبز', 'saudi_hazard_codes_suggested' => ''],
                ['hazard_id' => 'LH-053', 'type_code' => '?', 'hazard_ar' => 'نمو أثناء التبريد البطيء', 'saudi_hazard_codes_suggested' => ''],
                ['hazard_id' => 'LH-054', 'type_code' => 'B', 'hazard_ar' => 'نمو ميكروبي بسبب سوء الزمن / الحرارة', 'saudi_hazard_codes_suggested' => ''],
            ],
            '04_stage_hazards' => [
                $hazard('PN001-S01', 'LH-050', '2', '2', 'PRP', 'فحص'),
                $hazard('PN001-S02', 'LH-051', '5', '5', 'CCP'),
                $hazard('PN001-S03', 'LH-051', '4', '3', 'OPRP', 'خبز كامل'),
                $hazard('PN001-S03', 'LH-052', '5', '4', 'CCP'),
                $hazard('PN001-S04', 'LH-053', '', '', 'CCP'),
                $hazard('PN001-S04', 'LH-054', '3', '3', 'OPRP'),
            ],
            '06_critical_limits' => [
                $limit('N001-L01-1', 'PN001-S03', 'LH-051', 'حرارة القلب 75 درجة', '>=', '75', 'FDA 2026 3-401.11'),
                $limit('N001-L02-1', 'PN001-S03', 'LH-052', 'حرارة الفرن 180 درجة', '>=', '180', 'سجل الخبز'),
                $limit('N001-L03-1', 'PN001-S04', 'LH-053', 'غير معتمد بعد', record: str_repeat('نموذج فحص ', 8)),
                $limit('N001-L04-1', 'PN001-S01', 'LH-050', 'درجة الحرارة (-18C / -2C)', '<=', '-18'),
                $limit('N001-L05-1', 'PN001-S04', 'LH-099', 'غير محدد'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decisions(): array
    {
        return [
            'skip_products' => ['N002' => 'duplicate'],
            'products' => ['N001' => ['name_ar' => 'كيكة الشوكولاتة', 'name_en' => 'Chocolate cake'], 'N003' => ['sector' => 'SEC-01']],
            'drop_stage_names' => ['الخطورة'],
            'hazard_aliases' => ['LH-050' => 'LH-20'],
            'hazard_types' => ['LH-053' => 'B'],
            'skip_limits' => ['N001-L05-1' => 'no hazard'],
            'clear_limit_values' => ['N001-L04-1' => 'freezing limit on receiving'],
            'empty_limit_texts' => ['غير معتمد بعد'],
            'drop_option_labels' => ['من ملف العميل'],
            'attached_justification' => 'من خطة التحكم',
        ];
    }

    /**
     * @return array{files: array<string, list<array<string, mixed>>>, glossary: array<string, string>, report: list<string>}
     */
    private function merge(?array $reference = null): array
    {
        return (new PlanWorkbookMerger)->merge(self::SOURCE, $this->sheets(), $reference ?? $this->reference(), $this->decisions());
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function newRows(array $rows, string $prefix): array
    {
        return array_values(array_filter($rows, fn (array $row): bool => str_starts_with((string) ($row['code'] ?? $row['stage']), $prefix)));
    }

    public function test_appends_products_after_the_last_code_with_decisions_and_related_product_fields(): void
    {
        $result = $this->merge();
        $products = $result['files']['products.json'];

        $this->assertSame(['PRD-0001', 'PRD-0002', 'PRD-0003'], array_column($products, 'code'));
        $this->assertSame(['code' => 'PRD-0002', 'batch_code' => 'CAK', 'name_ar' => 'كيكة الشوكولاتة', 'sector' => 'SEC-05', 'activity' => 'خبز وتعبئة',
            'storage' => 'CHILLED', 'recall_example' => 'تلوث', 'source' => self::SOURCE, 'source_id' => 'N001'], $products[1]);
        $this->assertSame(['SEC-01', 'UNSPECIFIED', 'N003'], [$products[2]['sector'], $products[2]['storage'], $products[2]['source_id']]);
        $this->assertSame(['كيكة الشوكولاتة' => 'Chocolate cake'], $result['glossary']);
    }

    public function test_drops_header_stages_and_renumbers_with_links_skipping_them(): void
    {
        $stages = $this->newRows($this->merge()['files']['stages.json'], 'P002-');

        $this->assertSame(['P002-S01', 'P002-S02', 'P002-S03'], array_column($stages, 'code'));
        $this->assertSame(['استلام', 'خبز', 'تبريد'], array_column($stages, 'name_ar'));
        $this->assertSame(['P002-S02', 'P002-S03', null], array_column($stages, 'next'));
        $this->assertSame([1, 2, 3], array_column($stages, 'sequence'));
    }

    public function test_merges_hazards_by_decision_and_identical_wording_and_keeps_the_stronger_row(): void
    {
        $files = $this->merge()['files'];
        $hazards = array_column($this->newRows($files['stage_hazards.json'], 'P002-'), null, 'stage');

        $this->assertSame('LH-20', $hazards['P002-S01']['hazard'], 'Decision alias to the existing library.');

        // LH-052 has the same wording as LH-051: one row, the CCP (5 × 4) wins and keeps the OPRP row's measure.
        $baking = array_values(array_filter($files['stage_hazards.json'], fn (array $row): bool => $row['stage'] === 'P002-S02'));
        $this->assertCount(1, $baking);
        $this->assertSame(['LH-051', 'CCP', 5, 4, 'خبز كامل'], [$baking[0]['hazard'], $baking[0]['plan_class'], $baking[0]['severity'], $baking[0]['likelihood'], $baking[0]['control_measure']]);

        // LH-054 has the existing LH-05 wording (punctuation aside).
        $cooling = array_column(array_filter($files['stage_hazards.json'], fn (array $row): bool => $row['stage'] === 'P002-S03'), 'hazard');
        $this->assertEqualsCanonicalizing(['LH-053', 'LH-05'], $cooling);

        $library = array_column($files['general_hazards.json'], null, 'code');
        $this->assertSame(['LH-05', 'LH-20', 'LH-051', 'LH-053'], array_keys($library));
        $this->assertSame(['B', self::SOURCE], [$library['LH-053']['type'], $library['LH-053']['source']]);
    }

    public function test_builds_limit_cards_with_alternatives_placeholders_and_cleared_values(): void
    {
        $limits = array_column($this->newRows($this->merge()['files']['critical_limits.json'], '002-'), null, 'code');

        // Both baking limits sit on the merged hazard: one card (numbering continues after LC-0040), two alternatives.
        $this->assertSame(['002-LC-0041-1', '002-LC-0041-2'], array_keys(array_filter($limits, fn (array $row): bool => $row['card'] === '002-LC-0041')));
        $this->assertTrue($limits['002-LC-0041-1']['is_default']);
        $this->assertFalse($limits['002-LC-0041-2']['is_default']);
        $this->assertSame(['>=', 75, '°C', '', 'FDA 2026 3-401.11', ''], [
            $limits['002-LC-0041-1']['operator'], $limits['002-LC-0041-1']['target_value'], $limits['002-LC-0041-1']['unit'],
            $limits['002-LC-0041-1']['option_label'], $limits['002-LC-0041-1']['reference_note'], $limits['002-LC-0041-1']['record_code_pattern'],
        ]);
        $this->assertSame('سجل الخبز', $limits['002-LC-0041-2']['record_code_pattern']);

        // "Not approved yet" is no value: an option-0 card.
        $this->assertSame([0, false, '', 'P002-S03', 'LH-053'], [
            $limits['002-LC-0042-0']['option'], $limits['002-LC-0042-0']['is_default'], $limits['002-LC-0042-0']['limit_text'],
            $limits['002-LC-0042-0']['stage'], $limits['002-LC-0042-0']['hazard'],
        ]);

        // A record name too long for record_code_pattern (varchar 64) is kept as the reference note.
        $this->assertSame(['', trim(str_repeat('نموذج فحص ', 8))], [$limits['002-LC-0042-0']['record_code_pattern'], $limits['002-LC-0042-0']['reference_note']]);

        // A wrong freezing limit is cleared, leaving an empty card on that hazard.
        $this->assertNull($limits['002-LC-0043-0']['target_value']);
        $this->assertSame(['', 'LH-20'], [$limits['002-LC-0043-0']['operator'], $limits['002-LC-0043-0']['hazard']]);

        // The OPRP on LH-05 had no limit at all: it still gets a card.
        $this->assertSame(['P002-S03', 'LH-05', 'OPRP', 0], [$limits['002-LC-0044-0']['stage'], $limits['002-LC-0044-0']['hazard'], $limits['002-LC-0044-0']['control_class'], $limits['002-LC-0044-0']['option']]);
        $this->assertCount(5, $limits);
    }

    public function test_attaches_a_limit_whose_hazard_was_missing_from_the_analysis(): void
    {
        $sheets = $this->sheets();
        $sheets['06_critical_limits'][] = [...$sheets['06_critical_limits'][0], 'limit_id' => 'N001-L06-1', 'stage_id' => 'PN001-S01', 'hazard_id' => 'LH-053', 'limit_text_ar' => 'أقل من 5 درجات', 'operator' => ''];

        $files = (new PlanWorkbookMerger)->merge(self::SOURCE, $sheets, $this->reference(), $this->decisions())['files'];
        $attached = array_values(array_filter($files['stage_hazards.json'], fn (array $row): bool => $row['stage'] === 'P002-S01' && $row['hazard'] === 'LH-053'));

        $this->assertCount(1, $attached);
        $this->assertSame(['CCP', null, 'من خطة التحكم', true], [$attached[0]['plan_class'], $attached[0]['severity'], $attached[0]['justification'], $attached[0]['ccp_candidate']]);
        $this->assertContains('أقل من 5 درجات', array_column($files['critical_limits.json'], 'limit_text'));
    }

    public function test_running_again_replaces_the_earlier_rows_with_the_same_codes(): void
    {
        $first = $this->merge()['files'];
        $second = $this->merge($first)['files'];

        $this->assertSame($first, $second);
    }

    public function test_numbering_can_start_later_and_moves_codes_from_an_earlier_run(): void
    {
        // The earlier run numbered PRD-0002, PRD-0003; padding pushes one of them past 401 to catch partial reuse.
        $earlier = $this->merge()['files'];
        $earlier['products.json'][2]['code'] = 'PRD-0450';
        $decisions = [...$this->decisions(), 'first_product_number' => 401];

        $files = (new PlanWorkbookMerger)->merge(self::SOURCE, $this->sheets(), $earlier, $decisions)['files'];

        $this->assertSame(['PRD-0001', 'PRD-0401', 'PRD-0402'], array_column($files['products.json'], 'code'));
        $this->assertSame([], $this->newRows($files['stages.json'], 'P002-'), 'The earlier run\'s rows are gone.');
        $this->assertSame('P401-S01', $this->newRows($files['stages.json'], 'P401-')[0]['code']);
        $this->assertSame('401-LC-0041-1', $this->newRows($files['critical_limits.json'], '401-')[0]['code']);
    }

    public function test_a_product_without_a_sector_stops_the_merge(): void
    {
        $decisions = $this->decisions();
        unset($decisions['products']['N003']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Product N003 has no sector');

        (new PlanWorkbookMerger)->merge(self::SOURCE, $this->sheets(), $this->reference(), $decisions);
    }
}
