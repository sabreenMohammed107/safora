<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\GeneralHazard;
use App\Models\PlanDraft;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use App\Services\Haccp\Drafts\DraftGapFinder;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

/**
 * Draft HACCP plans: an uploaded seed workbook becomes drafts whose items point at their rows, the gap finder
 * suggests what similar products have, and «إنشاء المنتج» creates the library product from the accepted items only.
 */
class PlanDraftTest extends TestCase
{
    use RefreshDatabase;

    private Sector $sector;

    private StorageType $storage;

    protected function setUp(): void
    {
        parent::setUp();
        config(['assistant.enabled' => true, 'assistant.api_key' => 'test-key', 'assistant.base_url' => 'https://claude.test']);
        $this->sector = Sector::factory()->create(['key' => 'SEC-05']);
        $this->storage = StorageType::factory()->create(['code' => 'FROZEN']);
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    /**
     * A minimal .xlsx (inline strings) with these sheets: name => rows, the first row being the header.
     *
     * @param  array<string, list<list<string|int|float>>>  $sheets
     */
    private function workbook(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wb').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $entries = '';
        $relations = '';
        $index = 0;

        foreach ($sheets as $name => $rows) {
            $index++;
            $entries .= '<sheet name="'.$name.'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
            $relations .= '<Relationship Id="rId'.$index.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';
            $xml = '';

            foreach ($rows as $r => $row) {
                $cells = '';

                foreach (array_values($row) as $c => $value) {
                    $cells .= '<c r="'.chr(65 + $c).($r + 1).'" t="inlineStr"><is><t>'.htmlspecialchars((string) $value, ENT_XML1).'</t></is></c>';
                }

                $xml .= '<row r="'.($r + 1).'">'.$cells.'</row>';
            }

            $zip->addFromString("xl/worksheets/sheet{$index}.xml", '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        }

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$entries.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relations.'</Relationships>');
        $zip->close();

        return $path;
    }

    /**
     * A library product with stages (each stage: name => [[hazard code, S, L, class, limit value or null], …]).
     *
     * @param  array<string, list<array{0: string, 1: int, 2: int, 3: string, 4: ?float}>>  $stages
     */
    private function libraryProduct(string $code, string $name, array $stages): Product
    {
        $product = Product::factory()->create(['code' => $code, 'name' => ['ar' => $name], 'sector_id' => $this->sector->id, 'storage_type_id' => $this->storage->id]);
        $sequence = 0;

        foreach ($stages as $stageName => $hazards) {
            $stage = ProductStage::factory()->create(['product_id' => $product->id, 'code' => 'P'.substr($code, 5).'-S0'.(++$sequence), 'sequence' => $sequence, 'name' => ['ar' => $stageName]]);

            foreach ($hazards as [$hazardCode, $severity, $likelihood, $class, $limit]) {
                $general = GeneralHazard::query()->firstWhere('code', $hazardCode) ?? GeneralHazard::factory()->create(['code' => $hazardCode]);
                $stageHazard = StageHazard::factory()->create(['stage_id' => $stage->id, 'general_hazard_id' => $general->id, 'severity' => $severity, 'likelihood' => $likelihood, 'plan_class' => StageHazardClass::from($class)]);

                if ($limit !== null) {
                    $card = substr($code, 5).'-LC-'.str_pad((string) $stageHazard->id, 4, '0', STR_PAD_LEFT);
                    StageCriticalLimit::factory()->create(['stage_hazard_id' => $stageHazard->id, 'code' => $card.'-1', 'card' => $card, 'target_value' => $limit]);
                }
            }
        }

        return $product;
    }

    public function test_an_uploaded_workbook_becomes_a_draft_that_points_at_its_rows(): void
    {
        GeneralHazard::factory()->create(['code' => 'LH-01', 'name' => ['ar' => 'نمو ميكروبي في الخامات']]);
        $path = $this->workbook([
            '01_products' => [
                ['product_id', 'product_name', 'sector_id', 'storage_type', 'batch_code'],
                ['N001', 'سمبوسة مجمدة', 'SEC-05', 'FROZEN', 'smb'],
            ],
            '02_stages' => [
                ['stage_id', 'product_id', 'seq', 'stage_name', 'is_conditional'],
                ['PN001-S01', 'N001', '1', 'استلام الخامات', 'لا'],
                ['PN001-S02', 'N001', '2', 'القلي', 'لا'],
                ['PN001-S03', 'N001', '3', 'stage_name', ''],
            ],
            '03_hazard_library' => [
                ['hazard_id', 'type_code', 'hazard_ar'],
                ['H1', 'B', 'نمو ميكروبى فى الخامات'],
                ['H2', 'C', 'زيت قلي متأكسد'],
            ],
            '04_stage_hazards' => [
                ['stage_id', 'hazard_id', 'S', 'L', 'control_measure', 'control_class'],
                ['PN001-S01', 'H1', '3', '2', 'فحص الخامات', 'PRP'],
                ['PN001-S02', 'H2', '4', '3', 'تغيير الزيت', 'CCP'],
            ],
            '06_critical_limits' => [
                ['limit_id', 'stage_id', 'hazard_id', 'operator', 'target_value', 'unit', 'monitoring'],
                ['L1', 'PN001-S02', 'H2', '≤', '25', '%', 'شريط اختبار'],
            ],
        ]);

        $response = $this->postJson(route('admin.assistant.upload'), ['file' => new UploadedFile($path, 'samosa.xlsx', null, null, true)])
            ->assertCreated()
            ->assertJsonPath('ui.0.type', 'draft');

        $draft = PlanDraft::sole();
        $this->assertStringContainsString($draft->code, $response->json('followup'));
        $this->assertSame(PlanDraft::SOURCE_EXCEL, $draft->source);
        $this->assertSame('samosa.xlsx', $draft->source_file);

        $data = $draft->data;
        $this->assertSame(['sector' => 'SEC-05', 'storage' => 'FROZEN', 'batch_code' => 'SMB'], array_intersect_key($data['product'], array_flip(['sector', 'storage', 'batch_code'])));
        $this->assertSame(['استلام الخامات', 'القلي'], array_map(fn (array $stage): string => $stage['name']['ar'], $data['stages']), 'the column header read as a stage is dropped');
        $this->assertSame('02_stages '.__('assistant.row').' 3', $data['stages'][1]['origin']['ref']);

        $matched = $data['stages'][0]['hazards'][0];
        $this->assertSame('LH-01', $matched['hazard'], 'same wording after folding (ى/ي)');
        $this->assertSame('accepted', $matched['status']);

        $new = $data['stages'][1]['hazards'][0];
        $this->assertNull($new['hazard']);
        $this->assertSame('زيت قلي متأكسد', $new['new_hazard']['name']['ar']);
        $this->assertSame(HazardGroup::Chemical->value, $new['new_hazard']['group']);
        $this->assertSame('suggested', $new['status'], 'a new library hazard waits for the admin');

        $limit = $new['limits'][0];
        $this->assertSame('<=', $limit['fields']['operator']);
        $this->assertSame(25.0, (float) $limit['fields']['target_value']);
        $this->assertSame('excel', $limit['origin']['type']);
        $this->assertSame('06_critical_limits '.__('assistant.row').' 2', $limit['origin']['ref']);
        $this->assertNotEmpty(array_filter($data['notes'], fn (string $note): bool => str_contains($note, 'stage_name')));
    }

    public function test_a_file_in_another_layout_is_refused(): void
    {
        $path = $this->workbook(['Sheet1' => [['a', 'b'], ['1', '2']]]);

        $this->postJson(route('admin.assistant.upload'), ['file' => new UploadedFile($path, 'other.xlsx', null, null, true)])
            ->assertUnprocessable()
            ->assertJsonPath('error', true);

        $this->assertSame(0, PlanDraft::count());
    }

    public function test_the_gap_finder_suggests_what_most_similar_products_have(): void
    {
        $stages = fn (?float $limit): array => [
            'استلام الخامات' => [['LH-01', 3, 2, 'PRP', null]],
            'تشكيل العجين' => [['LH-02', 2, 2, 'PRP', null]],
            'القلي' => [['LH-07', 5, 3, 'CCP', $limit]],
            'التبريد السريع' => [['LH-09', 4, 3, 'OPRP', null]],
        ];
        $this->libraryProduct('PRD-0041', 'سمبوسة لحم', $stages(72));
        $this->libraryProduct('PRD-0042', 'سمبوسة جبن', $stages(74));
        $this->libraryProduct('PRD-0043', 'سمبوسة خضار', $stages(null));

        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(['ar' => 'سمبوسة دجاج']));
        $builder->setProduct(['sector' => 'SEC-05', 'storage' => 'FROZEN']);
        $builder->addStage(['ar' => 'استلام الخامات'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $fry = $builder->addStage(['ar' => 'قلي'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $builder->addHazard($fry, 'LH-07', null, null, null, 'CCP', null, PlanDraftBuilder::origin('admin', 'chat'));

        $found = app(DraftGapFinder::class)->find($builder->data());
        $data = $found['data'];
        $names = array_map(fn (array $stage): string => $stage['name']['ar'], $data['stages']);

        $this->assertSame(['استلام الخامات', 'تشكيل العجين', 'قلي', 'التبريد السريع'], $names, 'missing stages suggested in the similar products\' order');
        $this->assertSame('suggested', $data['stages'][1]['status']);
        $this->assertSame('similar', $data['stages'][1]['origin']['type']);

        $fried = $data['stages'][2]['hazards'][0];
        $this->assertSame([5, 3, 'suggested'], [$fried['severity'], $fried['likelihood'], $fried['sl_status']], 'S×L from the same hazard at the similar stages');
        $this->assertSame('suggested', $fried['limits'][0]['status']);
        $this->assertContains((float) $fried['limits'][0]['fields']['target_value'], [72.0, 74.0], 'a limit copied from the library');
        $this->assertContains('LH-01', array_column($data['stages'][0]['hazards'], 'hazard'), 'the hazard every similar receiving stage has');

        // A rejected suggestion is not made again.
        $rejected = new PlanDraftBuilder($data);
        $rejected->decide($data['stages'][1]['key'], false);
        $again = app(DraftGapFinder::class)->find($rejected->data());
        $this->assertSame([], $again['added']);
    }

    public function test_create_the_product_from_the_accepted_items_only(): void
    {
        $this->libraryProduct('PRD-0041', 'سمبوسة لحم', ['القلي' => [['LH-07', 5, 3, 'CCP', 72]]]);
        GeneralHazard::factory()->create(['code' => 'LH-09', 'name' => ['ar' => 'نمو أبواغ']]);
        $limitCode = StageCriticalLimit::query()->value('code');

        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(['ar' => 'سمبوسة دجاج', 'en' => 'Chicken samosa']));
        $builder->setProduct(['sector' => 'SEC-05', 'storage' => 'FROZEN', 'batch_code' => 'SMC']);
        $fry = $builder->addStage(['ar' => 'القلي'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $ccp = $builder->addHazard($fry, 'LH-07', null, 5, 3, 'CCP', 'قلي كافٍ', PlanDraftBuilder::origin('admin', 'chat'));
        $builder->copyLimit($ccp, $limitCode);
        $builder->addHazard($fry, 'LH-09', null, 4, 4, 'OPRP', null, PlanDraftBuilder::origin('admin', 'chat'));
        $rejected = $builder->addHazard($fry, null, ['name' => ['ar' => 'زيت متأكسد'], 'group' => 'chemical'], 3, 3, 'PRP', null, PlanDraftBuilder::origin('excel', '04_stage_hazards صف 3'));
        $builder->decide($rejected, false);
        $accepted = $builder->addHazard($fry, null, ['name' => ['ar' => 'بقايا مواد تنظيف'], 'group' => 'chemical'], 2, 2, 'PRP', null, PlanDraftBuilder::origin('excel', '04_stage_hazards صف 4'));
        $builder->decide($accepted, true);
        $builder->addStage(['ar' => 'التبريد السريع'], false, PlanDraftBuilder::origin('assistant', '', 'بعد القلي'));
        $draft = PlanDraft::factory()->create(['data' => $builder->data()]);

        $this->post(route('admin.reference.plan-drafts.commit', $draft))->assertRedirect();

        $product = Product::query()->where('name->en', 'Chicken samosa')->sole();
        $this->assertMatchesRegularExpression('/^PRD-\d{4}$/', $product->code);
        $this->assertSame([$this->sector->id, $this->storage->id, 'SMC'], [$product->sector_id, $product->storage_type_id, $product->batch_code]);
        $this->assertSame(['القلي'], $product->stages()->get()->map(fn (ProductStage $stage): string => $stage->name)->all(), 'the suggested stage is left out');

        $hazards = StageHazard::query()->whereIn('stage_id', $product->stages()->pluck('id'))->with(['generalHazard', 'criticalLimits'])->get()->keyBy(fn (StageHazard $hazard): string => $hazard->generalHazard->code);
        $this->assertCount(3, $hazards, 'the rejected new hazard is left out');
        $this->assertSame(72.0, $hazards['LH-07']->criticalLimits->sole()->target_value);
        $this->assertSame(StageHazardClass::Ccp, $hazards['LH-07']->plan_class);
        $empty = $hazards['LH-09']->criticalLimits->sole();
        $this->assertSame(0, $empty->option_no, 'a CCP/OPRP hazard without a limit gets an empty card');
        $this->assertFalse($empty->hasValue());

        $newHazard = GeneralHazard::query()->where('name->ar', 'بقايا مواد تنظيف')->sole();
        $this->assertSame(HazardGroup::Chemical, $newHazard->group);
        $this->assertFalse(GeneralHazard::query()->where('name->ar', 'زيت متأكسد')->exists());

        $draft->refresh();
        $this->assertSame([PlanDraft::STATUS_CREATED, $product->id], [$draft->status, $draft->product_id]);
        $this->assertTrue(AuditLog::query()->where('subject_type', Product::class)->where('subject_id', $product->id)->exists(), 'audited under the admin');

        // Created once.
        $this->post(route('admin.reference.plan-drafts.commit', $draft))->assertSessionHas('error');
        $this->assertSame(1, Product::query()->where('name->en', 'Chicken samosa')->count());
    }

    public function test_a_draft_without_a_sector_cannot_be_created(): void
    {
        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(['ar' => 'منتج']));
        $builder->addStage(['ar' => 'استلام'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $draft = PlanDraft::factory()->create(['data' => $builder->data()]);

        $this->post(route('admin.reference.plan-drafts.commit', $draft))->assertSessionHas('error');
        $this->assertSame(PlanDraft::STATUS_DRAFT, $draft->refresh()->status);
    }

    public function test_the_review_page_accepts_rejects_and_saves_the_product(): void
    {
        GeneralHazard::factory()->create(['code' => 'LH-07']);
        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(['ar' => 'سمبوسة']));
        $stage = $builder->addStage(['ar' => 'القلي'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $hazard = $builder->addHazard($stage, 'LH-07', null, 5, 3, null, null, PlanDraftBuilder::origin('assistant', '', 'سبب'));
        $draft = PlanDraft::factory()->create(['data' => $builder->data()]);

        $this->get(route('admin.reference.plan-drafts.show', $draft))->assertOk()->assertSee('سبب')->assertSee(__('assistant.drafts.accept'));
        $this->get(route('admin.reference.plan-drafts.index'))->assertOk()->assertSee($draft->code);

        $this->post(route('admin.reference.plan-drafts.decide', $draft), ['key' => $hazard, 'decision' => 'accept'])->assertRedirect();
        $this->assertSame('accepted', $draft->refresh()->data['stages'][0]['hazards'][0]['status']);

        $this->put(route('admin.reference.plan-drafts.update', $draft), ['name' => ['ar' => 'سمبوسة دجاج'], 'sector' => 'SEC-05', 'storage' => 'FROZEN', 'batch_code' => 'abc'])->assertRedirect();
        $this->assertSame(['ar' => 'سمبوسة دجاج'], $draft->refresh()->data['product']['name']);
        $this->assertSame('ABC', $draft->data['product']['batch_code']);

        $this->delete(route('admin.reference.plan-drafts.destroy', $draft))->assertRedirect(route('admin.reference.plan-drafts.index'));
        $this->assertSame(PlanDraft::STATUS_DISCARDED, $draft->refresh()->status);
        $this->post(route('admin.reference.plan-drafts.decide', $draft), ['key' => $hazard, 'decision' => 'reject'])->assertSessionHas('error');
    }

    public function test_any_item_can_be_rejected_and_accepted_again(): void
    {
        GeneralHazard::factory()->create(['code' => 'LH-07']);
        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(['ar' => 'سمبوسة']));
        $stage = $builder->addStage(['ar' => 'القلي'], false, PlanDraftBuilder::origin('excel', '02_stages صف 2'));
        $hazard = $builder->addHazard($stage, 'LH-07', null, 5, 3, 'CCP', null, PlanDraftBuilder::origin('excel', '04_stage_hazards صف 2'));
        $draft = PlanDraft::factory()->create(['data' => $builder->data()]);

        $this->get(route('admin.reference.plan-drafts.show', $draft))->assertOk()->assertSee(__('assistant.drafts.reject'));

        $this->post(route('admin.reference.plan-drafts.decide', $draft), ['key' => $hazard, 'decision' => 'reject'])
            ->assertRedirect(route('admin.reference.plan-drafts.show', $draft).'#item-'.$hazard);
        $this->assertSame('rejected', $draft->refresh()->data['stages'][0]['hazards'][0]['status']);

        $this->post(route('admin.reference.plan-drafts.decide', $draft), ['key' => $hazard, 'decision' => 'accept']);
        $this->assertSame('accepted', $draft->refresh()->data['stages'][0]['hazards'][0]['status']);
    }

    public function test_the_admin_edits_a_stage_a_hazard_and_a_limit_and_the_product_gets_the_edits(): void
    {
        $this->libraryProduct('PRD-0041', 'سمبوسة لحم', ['القلي' => [['LH-07', 5, 3, 'CCP', 72]]]);
        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(['ar' => 'سمبوسة دجاج']));
        $builder->setProduct(['sector' => 'SEC-05', 'storage' => 'FROZEN']);
        $stage = $builder->addStage(['ar' => 'قلي'], false, PlanDraftBuilder::origin('excel', '02_stages صف 2'));
        $hazard = $builder->addHazard($stage, 'LH-07', null, null, null, null, null, PlanDraftBuilder::origin('excel', '04_stage_hazards صف 2'));
        $limit = $builder->copyLimit($hazard, StageCriticalLimit::query()->value('code'));
        $draft = PlanDraft::factory()->create(['data' => $builder->data()]);

        $this->put(route('admin.reference.plan-drafts.items.update', [$draft, $stage]), ['_key' => $stage, 'name' => ['ar' => 'القلي العميق', 'en' => 'Deep frying'], 'is_conditional' => '1'])
            ->assertRedirect(route('admin.reference.plan-drafts.show', $draft).'#item-'.$stage);
        $this->put(route('admin.reference.plan-drafts.items.update', [$draft, $hazard]), ['_key' => $hazard, 'severity' => 5, 'likelihood' => 4, 'plan_class' => 'CCP', 'control_measure' => ['ar' => 'قلي حتى 75 درجة']]);
        $this->put(route('admin.reference.plan-drafts.items.update', [$draft, $limit]), ['_key' => $limit, 'operator' => '>=', 'target_value' => 75, 'unit' => '°C', 'monitoring' => ['ar' => 'ترمومتر لكل دفعة']]);
        $this->put(route('admin.reference.plan-drafts.items.update', [$draft, $limit]), ['_key' => $limit, 'operator' => 'range'])
            ->assertSessionHasErrors('value2');

        $data = $draft->refresh()->data;
        $this->assertSame(['ar' => 'القلي العميق', 'en' => 'Deep frying'], $data['stages'][0]['name']);
        $this->assertTrue($data['stages'][0]['is_conditional']);
        $edited = $data['stages'][0]['hazards'][0];
        $this->assertSame([5, 4, 'accepted', 'admin'], [$edited['severity'], $edited['likelihood'], $edited['sl_status'], $edited['sl_origin']['type']]);
        $this->assertSame('قلي حتى 75 درجة', $edited['control_measure']['ar']);
        $this->assertSame(75.0, (float) $edited['limits'][0]['fields']['target_value']);
        $this->assertSame('admin', $edited['limits'][0]['origin']['type']);
        $this->assertStringContainsString(StageCriticalLimit::query()->value('code'), $edited['limits'][0]['origin']['ref'], 'the edit keeps where the limit came from');

        $this->post(route('admin.reference.plan-drafts.commit', $draft))->assertRedirect();
        $product = Product::query()->where('name->ar', 'سمبوسة دجاج')->sole();
        $created = StageHazard::query()->whereIn('stage_id', $product->stages()->pluck('id'))->with('criticalLimits', 'stage')->sole();
        $this->assertSame('القلي العميق', $created->stage->name);
        $this->assertTrue($created->stage->is_conditional);
        $this->assertSame([5, 4], [$created->severity, $created->likelihood]);
        $this->assertSame(75.0, $created->criticalLimits->sole()->target_value);
    }
}
