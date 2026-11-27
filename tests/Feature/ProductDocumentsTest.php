<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Client;
use App\Models\GeneralHazard;
use App\Models\Product;
use App\Models\ProductPlanDetail;
use App\Models\ProductStage;
use App\Models\ProductTraceFile;
use App\Models\RiskClassRule;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use App\Services\Haccp\RawMaterialLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * HACCP plans (5_HACCPPlans.html) and traceability & recall (6_TraceabilityRecall.html): one document per
 * product, built from its stages, hazards, limits and recipe, saved back to the product.
 */
class ProductDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Product $milk;

    private GeneralHazard $pathogens;

    private GeneralHazard $metal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');

        $chilled = StorageType::factory()->create(['code' => 'CHILLED', 'name' => ['ar' => 'مبرد']]);
        $this->milk = Product::factory()->create([
            'code' => 'PRD-0011', 'batch_code' => 'MLK', 'storage_type_id' => $chilled->id,
            'name' => ['ar' => 'حليب مبستر'], 'recall_example' => ['ar' => 'فشل البسترة'],
        ]);
        $this->pathogens = GeneralHazard::factory()->create(['code' => 'LH-01', 'name' => ['ar' => 'ممرضات']]);
        $this->metal = GeneralHazard::factory()->create(['code' => 'LH-09', 'name' => ['ar' => 'شظايا معدنية']]);

        $receive = ProductStage::factory()->create(['product_id' => $this->milk->id, 'code' => 'P011-S01', 'sequence' => 1, 'name' => ['ar' => 'استلام الحليب']]);
        $pasteurise = ProductStage::factory()->create(['product_id' => $this->milk->id, 'code' => 'P011-S02', 'sequence' => 2, 'name' => ['ar' => 'البسترة']]);
        $this->milk->resequenceStages();

        StageHazard::factory()->create(['stage_id' => $receive->id, 'general_hazard_id' => $this->pathogens->id, 'plan_class' => StageHazardClass::Prp, 'severity' => 2, 'likelihood' => 2]);
        $ccp = StageHazard::factory()->create(['stage_id' => $pasteurise->id, 'general_hazard_id' => $this->pathogens->id, 'plan_class' => StageHazardClass::Ccp, 'severity' => 5, 'likelihood' => 3]);
        StageCriticalLimit::factory()->create(['stage_hazard_id' => $ccp->id, 'card' => '011-LC-0045', 'code' => '011-LC-0045-1', 'monitoring' => ['ar' => 'قياس لكل دفعة', 'en' => 'Each batch']]);
    }

    /**
     * The page's plan, as the browser sends it back.
     *
     * @return array<string, mixed>
     */
    private function payload(array $changes = []): array
    {
        return array_replace([
            'version' => '02', 'issueDate' => '01/12/2026', 'reviewCycle' => 'سنوياً', 'scope' => 'تصنيع – حليب', 'docStatus' => 'مسودة',
            'product' => [['item' => 'packaging', 'value' => 'عبوة 1 لتر', 'custom' => false], ['item' => 'بند خاص', 'value' => 'قيمة', 'custom' => true]],
            'raw' => [['key' => '', 'name' => 'حليب خام', 'role' => 'main', 'pct' => 100, 'nature' => '', 'allergens' => ['M'], 'halal' => false, 'hazards' => '', 'storage' => '', 'spec' => '', 'supplier' => '', 'origin' => '']],
            'flow' => [
                ['code' => 'P011-S02', 'name' => 'البسترة HTST', 'cond' => false],
                ['code' => 'P011-S01', 'name' => 'استلام الحليب', 'cond' => true],
                ['code' => 'P011-S03', 'name' => 'التعبئة', 'cond' => false],
            ],
            'hazards' => [
                ['stage' => 'P011-S02', 'hazard' => 'LH-01', 's' => 5, 'l' => 3, 'cls' => 'CCP', 'measure' => 'بسترة', 'just' => '', 'cand' => false],
                ['stage' => 'P011-S03', 'hazard' => 'LH-09', 's' => 3, 'l' => 2, 'cls' => 'OPRP', 'measure' => 'كاشف معادن', 'just' => '', 'cand' => false],
            ],
            'limits' => [
                ['code' => '011-LC-0045-1', 'stage' => 'P011-S02', 'hazard' => 'LH-01', 'text' => '≥72°C لمدة 15 ثانية', 'mon' => 'مسجل حرارة', 'resp' => 'المشغل', 'corr' => 'إعادة بسترة', 'ver' => 'مراجعة يومية'],
                ['code' => null, 'stage' => 'P011-S03', 'hazard' => 'LH-09', 'text' => 'Fe 1.5 mm', 'mon' => 'كل ساعة', 'resp' => '', 'corr' => '', 'ver' => ''],
            ],
        ], $changes);
    }

    public function test_plans_page_shows_the_first_product_and_its_template_sections(): void
    {
        $this->get(route('admin.haccp.product-plans.index'))->assertRedirect(route('admin.haccp.product-plans.show', 'PRD-0011'));

        $this->get(route('admin.haccp.product-plans.show', 'PRD-0011'))->assertOk()
            ->assertSee('HACCP-MLK-001')
            ->assertSeeText('حليب مبستر')
            ->assertSee('011-LC-0045-1')
            ->assertSeeText(__('plans.sections.raw'));
    }

    public function test_saving_a_plan_rewrites_stages_hazards_limits_and_plan_fields(): void
    {
        $this->putJson(route('admin.haccp.product-plans.update', 'PRD-0011'), $this->payload())->assertOk()
            ->assertJsonPath('plan.flow.0.code', 'P011-S02')
            ->assertJsonPath('plan.flow.2.name', 'التعبئة');

        $stages = $this->milk->stages()->get();
        $this->assertSame(['P011-S02', 'P011-S01', 'P011-S03'], $stages->pluck('code')->all());
        $this->assertTrue($stages[1]->is_conditional);
        $this->assertSame($stages[1]->id, $stages[0]->next_stage_id);

        $this->assertSame(2, StageHazard::query()->whereIn('stage_id', $stages->pluck('id'))->count(), 'The receipt hazard was removed.');

        $limit = StageCriticalLimit::query()->where('code', '011-LC-0045-1')->firstOrFail();
        $this->assertSame('مسجل حرارة', $limit->getTranslation('monitoring', 'ar'));
        $this->assertSame('Each batch', $limit->getTranslation('monitoring', 'en'), 'English text is kept.');

        $metal = StageHazard::query()->where('general_hazard_id', $this->metal->id)->firstOrFail();
        $this->assertSame(StageHazardClass::Oprp, $metal->plan_class);
        $this->assertSame('Fe 1.5 mm', $metal->criticalLimits()->sole()->getTranslation('limit_text', 'ar'));

        $detail = ProductPlanDetail::query()->where('product_id', $this->milk->id)->firstOrFail();
        $this->assertSame('02', $detail->version);
        $this->assertSame(['packaging' => 'عبوة 1 لتر'], $detail->description);
        $this->assertSame([['item' => 'بند خاص', 'value' => 'قيمة']], $detail->extra_rows);
        $this->assertSame('حليب خام', $detail->raw_materials[0]['name']);
    }

    public function test_saving_reclassifies_only_the_rows_whose_rating_changed(): void
    {
        RiskClassRule::factory()->create(['min_score' => 1, 'max_score' => 25, 'plan_class' => StageHazardClass::Oprp]);
        $keep = ['stage' => 'P011-S02', 'hazard' => 'LH-01', 's' => 5, 'l' => 3, 'cls' => 'CCP', 'measure' => '', 'just' => '', 'cand' => false];
        $flow = [['code' => 'P011-S01', 'name' => 'استلام الحليب', 'cond' => false], ['code' => 'P011-S02', 'name' => 'البسترة', 'cond' => false]];
        $rated = fn (): StageHazardClass => StageHazard::query()->whereHas('stage', fn ($query) => $query->where('code', 'P011-S02'))->sole()->plan_class;

        $this->putJson(route('admin.haccp.product-plans.update', 'PRD-0011'), $this->payload(['flow' => $flow, 'hazards' => [$keep], 'limits' => []]))->assertOk();
        $this->assertSame(StageHazardClass::Ccp, $rated(), 'An untouched row keeps its class.');

        $this->putJson(route('admin.haccp.product-plans.update', 'PRD-0011'), $this->payload(['flow' => $flow, 'hazards' => [[...$keep, 'l' => 4]], 'limits' => []]))->assertOk();
        $this->assertSame(StageHazardClass::Oprp, $rated(), 'A re-rated row follows the S×L bands.');
    }

    public function test_plan_validation_rejects_duplicate_hazards_and_foreign_stage_codes(): void
    {
        $duplicate = $this->payload(['hazards' => [
            ['stage' => 'P011-S02', 'hazard' => 'LH-01', 's' => 5, 'l' => 3, 'cls' => 'CCP', 'measure' => '', 'just' => '', 'cand' => false],
            ['stage' => 'P011-S02', 'hazard' => 'LH-01', 's' => 5, 'l' => 3, 'cls' => 'CCP', 'measure' => '', 'just' => '', 'cand' => false],
        ]]);
        $this->putJson(route('admin.haccp.product-plans.update', 'PRD-0011'), $duplicate)->assertUnprocessable()->assertJsonValidationErrors('hazards');

        $foreign = $this->payload(['flow' => [['code' => 'P999-S01', 'name' => 'مرحلة', 'cond' => false]], 'hazards' => [], 'limits' => []]);
        $this->putJson(route('admin.haccp.product-plans.update', 'PRD-0011'), $foreign)->assertUnprocessable()->assertJsonValidationErrors('flow');
        $this->assertSame(2, $this->milk->stages()->count(), 'Nothing was written.');
    }

    public function test_an_unchanged_suggested_recipe_is_not_stored_as_an_edit(): void
    {
        $water = Product::factory()->create(['code' => 'PRD-0001']);
        $suggested = app(RawMaterialLibrary::class)->suggested('PRD-0001');
        $this->assertNotEmpty($suggested);

        $this->putJson(route('admin.haccp.product-plans.update', 'PRD-0001'), $this->payload(['raw' => $suggested, 'flow' => [], 'hazards' => [], 'limits' => []]))->assertOk();

        $this->assertNull(ProductPlanDetail::query()->where('product_id', $water->id)->value('raw_materials'));
    }

    public function test_trace_file_is_generated_from_the_template_then_saved_and_reset(): void
    {
        $this->get(route('admin.haccp.product-trace.show', 'PRD-0011'))->assertOk()
            ->assertSee('TR-MLK-001')
            ->assertSee('MLK-260904-01')
            ->assertSeeText('فشل البسترة');

        $records = array_fill_keys(['tr01', 'tr02', 'tr03', 'tr04', 'tr05', 'tr06', 'tr07', 'tr08', 'tr09', 'tr10', 'tr11'], []);
        $records['tr02'] = [['batchCode' => 'MLK-1', 'customer' => 'موزع', 'qty' => '10', 'unknown' => 'x']];

        $this->putJson(route('admin.haccp.product-trace.update', 'PRD-0011'), ['notes' => 'ملاحظة', 'records' => $records])->assertOk()
            ->assertJsonPath('trace.edited', true)
            ->assertJsonPath('trace.records.tr02.0.customer', 'موزع');

        $file = ProductTraceFile::query()->where('product_id', $this->milk->id)->firstOrFail();
        $this->assertArrayNotHasKey('unknown', $file->records['tr02'][0]);
        $this->assertSame('', $file->records['tr02'][0]['city'], 'Missing fields are kept empty.');

        $this->delete(route('admin.haccp.product-trace.destroy', 'PRD-0011'))->assertRedirect(route('admin.haccp.product-trace.show', 'PRD-0011'));
        $this->assertModelMissing($file);
    }

    public function test_client_private_products_have_no_admin_documents(): void
    {
        $private = Product::factory()->create(['code' => 'PRD-7000', 'client_id' => Client::factory()->create()->id]);

        $this->get(route('admin.haccp.product-plans.show', $private->code))->assertNotFound();
        $this->get(route('admin.haccp.product-trace.show', $private->code))->assertNotFound();
    }

    public function test_documents_need_the_haccp_permission(): void
    {
        $role = AdminRole::factory()->granting([AdminPermission::ClientsView->value])->create();
        $this->actingAs(Admin::factory()->withRole($role)->create(), 'admin');

        $this->get(route('admin.haccp.product-plans.show', 'PRD-0011'))->assertForbidden();
        $this->putJson(route('admin.haccp.product-trace.update', 'PRD-0011'), [])->assertForbidden();
    }
}
