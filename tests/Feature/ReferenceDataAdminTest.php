<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\GeneralHazard;
use App\Models\Hazard;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use Database\Seeders\GeneralHazardSeeder;
use Database\Seeders\HaccpLibrarySeeder;
use Database\Seeders\HazardLibrarySeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ProductStageSeeder;
use Database\Seeders\SectorCategorySeeder;
use Database\Seeders\SectorSeeder;
use Database\Seeders\StageCriticalLimitSeeder;
use Database\Seeders\StorageTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The reference data from the seed workbook (v7): sectors, storage types, products — each product is a
 * HACCP plan with its own stages, the hazards at each stage (S × L, class) and their critical limits —
 * and the general hazard library. Seeding and links, the admin screens, delete guards, and editing a plan.
 */
class ReferenceDataAdminTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    /**
     * A product whose stages are named after the given Arabic names, in order, linked one to the next.
     *
     * @param  list<string>  $names
     */
    private function productWithStages(array $names): Product
    {
        $product = Product::factory()->create(['code' => 'PRD-0900']);

        foreach ($names as $index => $name) {
            $product->stages()->create(['code' => sprintf('P900-S%02d', $index + 1), 'sequence' => $index + 1, 'name' => ['ar' => $name]]);
        }

        $product->resequenceStages();

        return $product;
    }

    /**
     * @return list<string>
     */
    private function stageOrder(Product $product): array
    {
        return $product->stages()->get()->map(fn (ProductStage $stage): string => $stage->getTranslation('name', 'ar'))->all();
    }

    public function test_seeders_load_each_product_with_its_own_stages_hazards_and_limits(): void
    {
        $this->seed([
            SectorSeeder::class, SectorCategorySeeder::class, StorageTypeSeeder::class, ProductSeeder::class, ProductStageSeeder::class,
            HaccpLibrarySeeder::class, HazardLibrarySeeder::class, GeneralHazardSeeder::class, StageCriticalLimitSeeder::class,
        ]);

        // Main workbook (360 products, 46 hazards) + the merged new-plans workbook (110 products).
        $this->assertSame(470, Product::count());
        $this->assertSame(4907, ProductStage::count());
        $this->assertSame(282, GeneralHazard::count());
        $this->assertSame(12313, StageHazard::count());
        $this->assertSame(7716, StageCriticalLimit::count());
        $this->assertSame(0, Product::query()->doesntHave('stages')->count(), 'Every product has its own stages.');

        $water = Product::where('code', 'PRD-0001')->firstOrFail();
        $stages = $water->stages()->get();
        $this->assertSame(8, $stages->count());
        $this->assertSame('P001-S01', $stages->first()->code);
        $this->assertSame(range(1, 8), $stages->pluck('sequence')->all());
        $this->assertSame($stages->get(1)->id, $stages->first()->next_stage_id);
        $this->assertNull($stages->last()->next_stage_id);

        $pathogens = GeneralHazard::where('code', 'LH-01')->firstOrFail();
        $this->assertEqualsCanonicalizing(['HZ-B-001', 'HZ-B-002', 'HZ-B-012'], $pathogens->saudiHazards->pluck('code')->all());

        // Product → stage → hazard (S × L) → critical limit options.
        $htst = StageCriticalLimit::where('code', '011-LC-0045-1')->with('stageHazard.stage.product', 'stageHazard.generalHazard')->firstOrFail();
        $this->assertSame('PRD-0011', $htst->stageHazard->stage->product->code);
        $this->assertSame('P011-S04', $htst->stageHazard->stage->code);
        $this->assertSame('LH-12', $htst->stageHazard->generalHazard->code);
        $this->assertSame(15, $htst->stageHazard->score());
        $this->assertSame(StageHazardClass::Ccp, $htst->stageHazard->plan_class);
        $this->assertSame('≥ 72 °C · ≥ 15 s', $htst->summary());
        $this->assertTrue($htst->is_default);
        $this->assertSame(3, $htst->stageHazard->criticalLimits()->count(), 'HTST, batch and 75 °C are alternatives on one card.');
        $this->assertSame(0, StageHazard::query()->whereIn('plan_class', ['CCP', 'OPRP'])->doesntHave('criticalLimits')->count(), 'Every CCP/OPRP hazard has a limit card.');

        // A merged plan: numbered after the main workbook, its batch code taken from the related product.
        $grapeLeaves = Product::where('code', 'PRD-0401')->with('stages')->firstOrFail();
        $this->assertSame('ورق العنب', $grapeLeaves->getTranslation('name', 'ar'));
        $this->assertSame('CVL', $grapeLeaves->batch_code);
        $this->assertSame('P401-S01', $grapeLeaves->stages->first()->code);
        $this->assertSame('Fortified bread', Product::where('code', 'PRD-0483')->firstOrFail()->getTranslation('name', 'en'));
        $this->assertSame(0, ProductStage::query()->whereIn('name->ar', ['severity', 'Frequency', 'Evaluation', 'الخطورة', 'التكرار', 'التقييم'])->count());

        // Re-running keeps one row per code.
        $this->seed([ProductSeeder::class, ProductStageSeeder::class, GeneralHazardSeeder::class, StageCriticalLimitSeeder::class]);
        $this->assertSame(4907, ProductStage::count());
        $this->assertSame(12313, StageHazard::count());
        $this->assertSame(7716, StageCriticalLimit::count());
    }

    public function test_reference_screens_render_for_a_haccp_manager(): void
    {
        $product = $this->productWithStages(['استلام', 'بسترة']);
        $stage = $product->stages()->firstOrFail();
        StageHazard::factory()->for($stage, 'stage')->create(['plan_class' => StageHazardClass::Ccp]);
        $this->signIn();

        foreach ([
            route('admin.reference.sectors.index'), route('admin.reference.sectors.create'), route('admin.reference.sectors.edit', $product->sector),
            route('admin.reference.storage-types.index'), route('admin.reference.storage-types.create'),
            route('admin.reference.products.index'), route('admin.reference.products.create'), route('admin.reference.products.edit', $product),
            route('admin.reference.general-hazards.index'), route('admin.reference.general-hazards.create'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // The product page is its HACCP plan: the plan table, the flow diagram and the stage editor.
        $this->get(route('admin.reference.products.show', $product))
            ->assertOk()
            ->assertSeeInOrder([$product->name, __('reference.plan.title'), 'استلام', 'بسترة', __('reference.products.flow'), __('reference.stages.title')])
            ->assertSee('CCP × 1')
            ->assertSee($stage->hazards()->firstOrFail()->generalHazard->code);
    }

    public function test_reference_screens_need_the_haccp_permission(): void
    {
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();
        $this->actingAs($viewer, 'admin');

        $this->get(route('admin.reference.sectors.index'))->assertForbidden();
        $this->post(route('admin.reference.products.store'), [])->assertForbidden();
        $this->get(route('admin.reference.products.index'))->assertForbidden();
    }

    public function test_sectors_get_the_next_code_and_cannot_be_deleted_while_they_have_products(): void
    {
        Sector::factory()->create(['key' => 'SEC-17']);
        $this->signIn();

        $this->post(route('admin.reference.sectors.store'), ['name' => ['ar' => 'قطاع جديد', 'en' => 'New sector'], 'active' => '1'])
            ->assertRedirect(route('admin.reference.sectors.index'));

        $sector = Sector::where('key', 'SEC-18')->firstOrFail();
        $this->assertSame('New sector', $sector->getTranslation('name', 'en'));

        Product::factory()->for($sector)->create();
        $this->delete(route('admin.reference.sectors.destroy', $sector))->assertSessionHas('error');
        $this->assertModelExists($sector);

        $empty = Sector::factory()->create();
        $this->delete(route('admin.reference.sectors.destroy', $empty))->assertRedirect(route('admin.reference.sectors.index'));
        $this->assertModelMissing($empty);
    }

    public function test_storage_type_codes_are_upper_cased_unique_and_fixed(): void
    {
        StorageType::factory()->create(['code' => 'DRY']);
        $this->signIn();

        $this->post(route('admin.reference.storage-types.store'), ['code' => 'dry', 'name' => ['ar' => 'جاف']])->assertSessionHasErrors('code');
        $this->post(route('admin.reference.storage-types.store'), ['code' => 'deep_frozen', 'name' => ['ar' => 'تجميد عميق'], 'active' => '1'])->assertRedirect();

        $type = StorageType::where('code', 'DEEP_FROZEN')->firstOrFail();
        $this->put(route('admin.reference.storage-types.update', $type), ['code' => 'OTHER', 'name' => ['ar' => 'تجميد عميق جداً'], 'active' => '0'])->assertRedirect();

        $type->refresh();
        $this->assertSame('DEEP_FROZEN', $type->code);
        $this->assertFalse($type->active);
    }

    public function test_products_have_one_sector_and_one_storage_type_and_are_protected_once_in_use(): void
    {
        $sector = Sector::factory()->create();
        $storage = StorageType::factory()->create();
        Product::factory()->create(['code' => 'PRD-0360']);
        $this->signIn();

        $this->post(route('admin.reference.products.store'), ['name' => ['ar' => 'بدون تخزين'], 'sector_id' => $sector->id])
            ->assertSessionHasErrors('storage_type_id');

        $this->post(route('admin.reference.products.store'), [
            'name' => ['ar' => 'عصير برتقال'], 'sector_id' => $sector->id, 'storage_type_id' => $storage->id, 'batch_code' => 'ojc', 'active' => '1',
        ])->assertRedirect();

        $product = Product::where('code', 'PRD-0361')->firstOrFail();
        $this->assertTrue($product->sector->is($sector));
        $this->assertTrue($product->storageType->is($storage));
        $this->assertSame('OJC', $product->batch_code);

        $this->get(route('admin.reference.products.index', ['storage' => $storage->id]))->assertOk()->assertSee('PRD-0361')->assertDontSee('PRD-0360');

        $branch = ClientBranch::factory()->create();
        $branch->products()->attach($product);
        $this->delete(route('admin.reference.products.destroy', $product))->assertSessionHas('error');
        $this->assertModelExists($product);

        $branch->products()->detach($product);
        $this->delete(route('admin.reference.products.destroy', $product))->assertRedirect(route('admin.reference.products.index'));
        $this->assertModelMissing($product);
    }

    public function test_private_client_products_are_not_managed_here(): void
    {
        $private = Product::factory()->create(['client_id' => Client::factory()]);
        $this->signIn();

        $this->get(route('admin.reference.products.edit', $private))->assertNotFound();
        $this->get(route('admin.reference.products.show', $private))->assertNotFound();
        $this->delete(route('admin.reference.products.destroy', $private))->assertNotFound();
    }

    public function test_food_spoilage_is_a_general_hazard_type(): void
    {
        $this->signIn();

        $this->get(route('admin.reference.general-hazards.create'))->assertOk()->assertSee('الفساد الغذائي');
        $this->post(route('admin.reference.general-hazards.store'), [
            'group' => HazardGroup::Spoilage->value, 'name' => ['ar' => 'فساد المنتج قبل انتهاء الصلاحية'], 'active' => '1',
        ])->assertRedirect(route('admin.reference.general-hazards.index'));

        $hazard = GeneralHazard::query()->sole();
        $this->assertSame(HazardGroup::Spoilage, $hazard->group);
        $this->get(route('admin.reference.general-hazards.index', ['group' => 'spoilage']))->assertOk()->assertSee('فساد المنتج قبل انتهاء الصلاحية');
    }

    public function test_general_hazards_link_saudi_hazards_and_are_protected_while_used_at_a_stage(): void
    {
        $salmonella = Hazard::factory()->create(['code' => 'HZ-B-001']);
        $listeria = Hazard::factory()->create(['code' => 'HZ-B-002']);
        GeneralHazard::factory()->create(['code' => 'LH-46']);
        $this->signIn();

        $this->post(route('admin.reference.general-hazards.store'), [
            'group' => HazardGroup::Biological->value, 'name' => ['ar' => 'ممرضات في الوارد'],
            'saudi_hazards' => [$salmonella->id, $listeria->id], 'active' => '1',
        ])->assertRedirect(route('admin.reference.general-hazards.index'));

        $hazard = GeneralHazard::where('code', 'LH-47')->firstOrFail();
        $this->assertEqualsCanonicalizing(['HZ-B-001', 'HZ-B-002'], $hazard->saudiHazards->pluck('code')->all());

        $this->put(route('admin.reference.general-hazards.update', $hazard), ['group' => '', 'name' => ['ar' => 'ممرضات'], 'saudi_hazards' => [$listeria->id]])->assertRedirect();
        $hazard->refresh();
        $this->assertNull($hazard->group);
        $this->assertSame(['HZ-B-002'], $hazard->saudiHazards->pluck('code')->all());

        $stageHazard = StageHazard::factory()->for($hazard)->create();
        $this->get(route('admin.reference.general-hazards.edit', $hazard))->assertOk()->assertSee($stageHazard->stage->product->code);
        $this->delete(route('admin.reference.general-hazards.destroy', $hazard))->assertSessionHas('error');
        $this->assertModelExists($hazard);
    }

    public function test_general_hazard_cards_show_specific_hazards_stage_usage_and_ratings(): void
    {
        $salmonella = Hazard::factory()->create(['code' => 'HZ-B-001', 'name' => ['ar' => 'السالمونيلا', 'en' => 'Salmonella spp.']]);
        $pathogens = GeneralHazard::factory()->create(['code' => 'LH-01', 'group' => HazardGroup::Biological]);
        $pathogens->saudiHazards()->attach($salmonella);
        $unused = GeneralHazard::factory()->create(['code' => 'LH-02']);

        $chicken = $this->productWithStages(['استلام الدجاج', 'طهي', 'تبريد']);
        [$receiving, $cooking, $cooling] = $chicken->stages()->get()->all();
        $otherFirst = ProductStage::factory()->create();
        $otherSecond = ProductStage::factory()->create(['product_id' => $otherFirst->product_id, 'code' => 'P901-S02', 'sequence' => 2]);
        $ratings = [[$cooking, 5, 3, StageHazardClass::Ccp], [$receiving, 4, 2, StageHazardClass::Oprp], [$cooling, 4, 2, StageHazardClass::Oprp], [$otherFirst, 3, 2, StageHazardClass::Prp], [$otherSecond, 3, 1, StageHazardClass::Prp]];

        foreach ($ratings as [$stage, $severity, $likelihood, $class]) {
            StageHazard::factory()->for($pathogens)->create(['stage_id' => $stage->id, 'severity' => $severity, 'likelihood' => $likelihood, 'plan_class' => $class]);
        }

        $this->signIn();
        $response = $this->get(route('admin.reference.general-hazards.index'))
            ->assertOk()
            ->assertSee('HZ-B-001')
            ->assertSee('السالمونيلا')
            ->assertSee($cooking->code)
            ->assertSee(__('reference.hazards.card.view_all', ['count' => 5]));

        $usage = $response->viewData('usage');
        $this->assertSame(['stages' => 5, 'products' => 2, 'severity_min' => 3, 'severity_max' => 5, 'likelihood_min' => 1, 'likelihood_max' => 3, 'top_score' => 15, 'classes' => ['CCP' => 1, 'OPRP' => 2, 'PRP' => 2]], $usage[$pathogens->id]);
        $this->assertArrayNotHasKey($unused->id, $usage->all());

        $riskiest = $response->viewData('hazards')->firstWhere('id', $pathogens->id)->riskiestStageHazards;
        $this->assertCount(4, $riskiest);
        $this->assertSame([15, 8, 8, 6], $riskiest->map->score()->all());
    }

    public function test_product_stages_are_inserted_moved_and_deleted_in_order_with_next_links(): void
    {
        $product = $this->productWithStages(['استلام', 'تخزين', 'تعبئة']);
        [$receiving, $storage, $packing] = $product->stages()->get()->all();
        $this->signIn();

        $this->post(route('admin.reference.products.stages.store', $product), ['name' => ['ar' => 'بسترة'], 'after_stage_id' => $storage->id, 'is_conditional' => '1'])
            ->assertRedirect();
        $this->assertSame(['استلام', 'تخزين', 'بسترة', 'تعبئة'], $this->stageOrder($product));

        $pasteurization = ProductStage::where('code', 'P900-S04')->firstOrFail();
        $this->assertTrue($pasteurization->is_conditional);
        $this->assertSame($packing->id, $pasteurization->next_stage_id);
        $this->assertSame($pasteurization->id, $storage->fresh()->next_stage_id);

        $this->post(route('admin.reference.products.stages.store', $product), ['name' => ['ar' => 'اعتماد المورد'], 'position' => 'start'])->assertRedirect();
        $this->assertSame('اعتماد المورد', $this->stageOrder($product)[0]);

        $this->post(route('admin.reference.products.stages.move', [$product, $packing]), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['اعتماد المورد', 'استلام', 'تخزين', 'تعبئة', 'بسترة'], $this->stageOrder($product));
        $this->assertNull($pasteurization->fresh()->next_stage_id);

        $this->delete(route('admin.reference.products.stages.destroy', [$product, $receiving]))->assertRedirect();
        $this->assertSame(['اعتماد المورد', 'تخزين', 'تعبئة', 'بسترة'], $this->stageOrder($product));
        $this->assertSame(range(1, 4), $product->stages()->pluck('sequence')->all());
    }

    public function test_stage_routes_are_scoped_to_their_product(): void
    {
        $product = $this->productWithStages(['استلام']);
        $other = Product::factory()->create();
        $stage = $product->stages()->firstOrFail();
        $this->signIn();

        $this->put(route('admin.reference.products.stages.update', [$other, $stage]), ['name' => ['ar' => 'x']])->assertNotFound();
        $this->delete(route('admin.reference.products.stages.destroy', [$other, $stage]))->assertNotFound();
    }

    public function test_stage_hazards_are_added_updated_and_removed_once_per_stage(): void
    {
        $product = $this->productWithStages(['بسترة']);
        $stage = $product->stages()->firstOrFail();
        $hazard = GeneralHazard::factory()->create();
        $this->signIn();

        $payload = ['general_hazard_id' => $hazard->id, 'severity' => '5', 'likelihood' => '3', 'plan_class' => 'CCP', 'control_measure' => ['ar' => 'حرارة ≥72°C'], 'ccp_candidate' => '1'];

        $this->post(route('admin.reference.products.stages.hazards.store', [$product, $stage]), $payload)->assertRedirect();
        $this->post(route('admin.reference.products.stages.hazards.store', [$product, $stage]), $payload)->assertSessionHasErrors('general_hazard_id');

        $stageHazard = StageHazard::query()->whereBelongsTo($stage, 'stage')->sole();
        $this->assertSame(15, $stageHazard->score());
        $this->assertSame(StageHazardClass::Ccp, $stageHazard->plan_class);

        $this->put(route('admin.reference.products.stages.hazards.update', [$product, $stage, $stageHazard]), [...$payload, 'plan_class' => 'OPRP', 'ccp_candidate' => '0'])->assertRedirect();
        $this->assertSame(StageHazardClass::Oprp, $stageHazard->fresh()->plan_class);

        $this->delete(route('admin.reference.products.stages.hazards.destroy', [$product, $stage, $stageHazard]))->assertRedirect();
        $this->assertModelMissing($stageHazard);
    }

    public function test_critical_limit_alternatives_are_kept_per_stage_hazard_with_one_default(): void
    {
        $product = $this->productWithStages(['بسترة']);
        $stage = $product->stages()->firstOrFail();
        $stageHazard = StageHazard::factory()->for($stage, 'stage')->create(['plan_class' => StageHazardClass::Ccp, 'severity' => 5, 'likelihood' => 3]);
        $other = StageHazard::factory()->create();
        $this->signIn();

        $route = fn (string $action, array $extra = []) => route('admin.reference.products.stages.hazards.limits.'.$action, [$product, $stage, $stageHazard, ...$extra]);
        $htst = ['operator' => '>=', 'target_value' => '72', 'unit' => '°C', 'time_operator' => '>=', 'time_value' => '15', 'time_unit' => 's',
            'option_label' => ['ar' => 'البسترة HTST'], 'monitoring' => ['ar' => 'تسجيل مستمر'], 'control_class' => 'CCP', 'is_default' => '1'];

        $this->post($route('store'), $htst)->assertRedirect();
        $this->post($route('store'), ['operator' => 'range', 'target_value' => '63', 'unit' => '°C', 'is_default' => '1'])->assertSessionHasErrors('value2');
        $this->post($route('store'), ['operator' => '>=', 'target_value' => '63', 'unit' => '°C', 'time_operator' => '>=', 'time_value' => '30', 'time_unit' => 'min', 'is_default' => '1'])->assertRedirect();

        [$first, $second] = $stageHazard->criticalLimits()->get()->all();
        $this->assertSame($first->card, $second->card, 'Alternatives share the hazard\'s card.');
        $this->assertStringStartsWith('900-LC-', $first->card, 'Cards carry the product number, like the workbook.');
        $this->assertSame([1, 2], [$first->option_no, $second->option_no]);
        $this->assertSame('≥ 72 °C · ≥ 15 s', $first->summary());
        $this->assertFalse($first->fresh()->is_default, 'Only one default option per card.');
        $this->assertTrue($second->is_default);

        $this->put($route('update', [$first]), [...$htst, 'target_value' => '75'])->assertRedirect();
        $this->assertSame(75.0, $first->fresh()->target_value);
        $this->assertFalse($second->fresh()->is_default);

        $this->get(route('admin.reference.products.show', $product))->assertOk()->assertSee('≥ 75 °C · ≥ 15 s');

        $this->delete(route('admin.reference.products.stages.hazards.limits.destroy', [$product, $stage, $other, $first]))->assertNotFound();

        $this->delete($route('destroy', [$second]))->assertRedirect();
        $this->assertModelMissing($second);
    }

    public function test_a_plan_row_saves_the_hazard_and_its_default_limit_together(): void
    {
        $product = $this->productWithStages(['بسترة']);
        $stageHazard = StageHazard::factory()->for($product->stages()->firstOrFail(), 'stage')->create(['severity' => 4, 'likelihood' => 2, 'plan_class' => StageHazardClass::Oprp]);
        $default = StageCriticalLimit::factory()->for($stageHazard)->create(['code' => '900-LC-0900-1', 'card' => '900-LC-0900', 'is_default' => true]);
        $alternative = StageCriticalLimit::factory()->for($stageHazard)->create(['code' => '900-LC-0900-2', 'card' => '900-LC-0900', 'option_no' => 2, 'is_default' => false, 'target_value' => 63]);
        $this->signIn();

        $this->from(route('admin.reference.products.show', $product))
            ->put(route('admin.reference.products.plan-rows.update', [$product, $stageHazard]), [
                'severity' => '5', 'likelihood' => '3', 'plan_class' => 'CCP', 'control_measure' => ['ar' => 'برنامج حراري مثبت'],
                'limit' => ['operator' => '>=', 'target_value' => '75', 'unit' => '°C', 'time_operator' => '>=', 'time_value' => '15', 'time_unit' => 's', 'monitoring' => ['ar' => 'تسجيل مستمر']],
            ])
            ->assertRedirect(route('admin.reference.products.show', $product).'#row-'.$stageHazard->id)
            ->assertSessionHas('status');

        $stageHazard->refresh();
        $this->assertSame(15, $stageHazard->score());
        $this->assertSame(StageHazardClass::Ccp, $stageHazard->plan_class);
        $this->assertSame('≥ 75 °C · ≥ 15 s', $default->fresh()->summary());
        $this->assertSame('تسجيل مستمر', $default->fresh()->getTranslation('monitoring', 'ar'));
        $this->assertSame(63.0, $alternative->fresh()->target_value, 'Other alternatives are left alone.');

        $this->get(route('admin.reference.products.show', $product))->assertOk()->assertSee('≥ 75 °C · ≥ 15 s')->assertSee('تسجيل مستمر');
    }

    public function test_a_plan_row_without_a_limit_gets_a_new_card_and_rows_stay_in_their_product(): void
    {
        $product = $this->productWithStages(['تطهير']);
        $stageHazard = StageHazard::factory()->for($product->stages()->firstOrFail(), 'stage')->create(['plan_class' => StageHazardClass::Ccp]);
        $other = Product::factory()->create();
        $this->signIn();

        $route = route('admin.reference.products.plan-rows.update', [$product, $stageHazard]);

        $this->put($route, ['severity' => '5', 'likelihood' => '3', 'limit' => ['operator' => 'range', 'target_value' => '0', 'unit' => '°C']])
            ->assertSessionHasErrors('limit.value2');
        $this->assertSame(0, $stageHazard->criticalLimits()->count());

        $this->put($route, ['severity' => '5', 'likelihood' => '3', 'limit' => ['operator' => '>=', 'target_value' => '40', 'unit' => 'mJ/cm²', 'monitoring' => ['ar' => 'قراءة حساس UV مستمرة']]])->assertRedirect();
        $limit = $stageHazard->criticalLimits()->sole();
        $this->assertTrue($limit->is_default);
        $this->assertSame('≥ 40 mJ/cm²', $limit->summary());
        $this->assertStringStartsWith('900-LC-', $limit->card);
        $this->assertSame($limit->card.'-1', $limit->code);

        $this->put(route('admin.reference.products.plan-rows.update', [$other, $stageHazard]), ['severity' => '1'])->assertNotFound();
        $this->assertSame(5, $stageHazard->fresh()->severity);
    }
}
