<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use App\Models\BranchProductPlan;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\GeneralHazard;
use App\Models\Hazard;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RiskClassRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Product HACCP plans in the portal (docs/html-assets/11_ClientCenter.html): a plan per branch product,
 * read from SAFORA's plan until the branch's first change copies it; restore drops the copy; the
 * hazards, control points and limits screens are drawn from the same plans.
 */
class PortalProductPlanTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $riyadh;

    private ClientBranch $jeddah;

    private ClientUser $owner;

    private Product $product;

    private ProductStage $receiving;

    private ProductStage $cooking;

    private GeneralHazard $pathogens;

    private GeneralHazard $glass;

    private StageHazard $cookingHazard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlanSeeder::class, RiskClassRuleSeeder::class]);
        $this->client = Client::factory()->active()->create();
        $this->riyadh = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->jeddah = ClientBranch::factory()->for($this->client)->create(['name' => 'Jeddah']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        $this->product = Product::factory()->create(['code' => 'PRD-0001', 'batch_code' => 'MLK', 'name' => ['ar' => 'حليب مبستر', 'en' => 'Pasteurised milk']]);
        $this->receiving = ProductStage::factory()->for($this->product)->create(['code' => 'P001-S01', 'sequence' => 1, 'name' => ['ar' => 'الاستلام', 'en' => 'Receiving']]);
        $this->cooking = ProductStage::factory()->for($this->product)->create(['code' => 'P001-S02', 'sequence' => 2, 'name' => ['ar' => 'البسترة', 'en' => 'Pasteurisation']]);
        $this->pathogens = GeneralHazard::factory()->create(['code' => 'LH-01', 'name' => ['ar' => 'ممرضات', 'en' => 'Pathogens']]);
        $this->glass = GeneralHazard::factory()->create(['code' => 'LH-02', 'name' => ['ar' => 'زجاج', 'en' => 'Glass']]);

        StageHazard::factory()->for($this->receiving, 'stage')->for($this->pathogens)->create(['severity' => 2, 'likelihood' => 2, 'plan_class' => StageHazardClass::Prp]);
        $this->cookingHazard = StageHazard::factory()->for($this->cooking, 'stage')->for($this->pathogens)->create(['severity' => 5, 'likelihood' => 3, 'plan_class' => StageHazardClass::Ccp]);
        StageCriticalLimit::factory()->for($this->cookingHazard)->create(['code' => '001-LC-0001-1', 'card' => '001-LC-0001', 'option_no' => 1]);

        $this->riyadh->products()->attach($this->product);
    }

    private function asOwnerIn(?ClientBranch $branch): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $branch?->id ?? PortalSession::ALL_BRANCHES]);
    }

    private function copy(): ?BranchProductPlan
    {
        return BranchProductPlan::query()->where('branch_id', $this->riyadh->id)->where('product_id', $this->product->id)->first();
    }

    public function test_plans_list_shows_the_open_branch_products_with_document_numbers(): void
    {
        $other = Product::factory()->create(['name' => ['ar' => 'منتج آخر']]);
        $this->jeddah->products()->attach($other);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.index'))
            ->assertOk()
            ->assertSee('حليب مبستر')
            ->assertSee('HACCP-MLK-001')
            ->assertSee('1 CCP')
            ->assertDontSee('منتج آخر');

        $this->asOwnerIn(null)->get(route('portal.product-plans.index'))
            ->assertOk()
            ->assertSee('حليب مبستر')
            ->assertSee('منتج آخر');
    }

    public function test_the_branch_reads_the_safora_plan_until_its_first_change_copies_it(): void
    {
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $this->product->code))
            ->assertOk()
            ->assertSee('البسترة')
            ->assertSee('≥ 72 °C · ≥ 15 s')
            ->assertSee(__('product_plans.show.safora_plan'));
        $this->assertNull($this->copy());

        $this->asOwnerIn($this->riyadh)
            ->put(route('portal.product-plans.rows.update', [$this->product->code, 'P001-S02', 'LH-01']), [
                'severity' => 2, 'likelihood' => 2, 'plan_class' => 'CCP',
                'control_measure' => ['ar' => 'بسترة عند 75'],
                'limit' => ['operator' => '>=', 'target_value' => 75, 'unit' => '°C'],
            ])
            ->assertRedirect(route('portal.product-plans.show', $this->product->code).'#row-P001-S02-LH-01');

        $plan = $this->copy();
        $this->assertNotNull($plan);
        $hazard = collect($plan->data['hazards'])->firstWhere('stage', 'P001-S02');
        $this->assertSame([2, 2], [$hazard['s'], $hazard['l']]);
        $this->assertSame('PRP', $hazard['cls'], 'S×L 4 falls in the default PRP band, which overrides the posted class.');
        $this->assertSame(['ar' => 'بسترة عند 75'], $hazard['measure']);
        $this->assertEquals(75, collect($plan->data['limits'])->firstWhere('code', '001-LC-0001-1')['v1']);

        // SAFORA's plan is untouched, and the copy is logged.
        $this->assertSame(5, $this->cookingHazard->fresh()->severity);
        $this->assertEquals(72, StageCriticalLimit::query()->where('code', '001-LC-0001-1')->value('target_value'));
        $this->assertSame('plan_copied', $this->client->activityLogs()->latest('id')->value('event'));

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $this->product->code))
            ->assertSee(__('product_plans.show.branch_copy', ['branch' => 'Riyadh']))
            ->assertSee('≥ 75 °C');

        // Another branch still reads the SAFORA plan.
        $this->jeddah->products()->attach($this->product);
        $this->asOwnerIn($this->jeddah)->get(route('portal.product-plans.show', $this->product->code))
            ->assertSee('≥ 72 °C')
            ->assertDontSee('≥ 75 °C');
    }

    public function test_stages_are_added_moved_renamed_and_deleted_in_the_copy(): void
    {
        $this->asOwnerIn($this->riyadh)
            ->post(route('portal.product-plans.stages.store', $this->product->code), ['name' => ['ar' => 'التعبئة'], 'is_conditional' => '1', 'after' => 'P001-S01'])
            ->assertRedirect(route('portal.product-plans.show', $this->product->code).'#stage-P001-S03');

        $stages = collect($this->copy()->data['stages'])->sortBy('seq')->values();
        $this->assertSame(['P001-S01', 'P001-S03', 'P001-S02'], $stages->pluck('code')->all());
        $this->assertTrue($stages[1]['cond']);

        $this->asOwnerIn($this->riyadh)->post(route('portal.product-plans.stages.move', [$this->product->code, 'P001-S03']), ['direction' => 'up']);
        $this->asOwnerIn($this->riyadh)->put(route('portal.product-plans.stages.update', [$this->product->code, 'P001-S03']), ['name' => ['ar' => 'تعبئة معقمة'], 'is_conditional' => '0']);

        $stages = collect($this->copy()->data['stages'])->sortBy('seq')->values();
        $this->assertSame(['P001-S03', 'P001-S01', 'P001-S02'], $stages->pluck('code')->all());
        $this->assertSame([1, 2, 3], $stages->pluck('seq')->all());
        $this->assertSame('تعبئة معقمة', $stages[0]['name']['ar']);

        $this->asOwnerIn($this->riyadh)->delete(route('portal.product-plans.stages.destroy', [$this->product->code, 'P001-S02']))->assertRedirect();

        $plan = $this->copy()->data;
        $this->assertSame(['P001-S03', 'P001-S01'], collect($plan['stages'])->sortBy('seq')->pluck('code')->values()->all());
        $this->assertSame([], collect($plan['limits'])->where('stage', 'P001-S02')->all(), 'A deleted stage takes its hazards and limits with it.');
        $this->assertSame(2, ProductStage::query()->where('product_id', $this->product->id)->count());
    }

    public function test_a_stage_is_saved_over_ajax_as_json(): void
    {
        $show = route('portal.product-plans.show', $this->product->code);
        $url = route('portal.product-plans.stages.update', [$this->product->code, 'P001-S01']);

        // The page marks the regions the AJAX save refreshes, and the stage form is a liveForm.
        $this->asOwnerIn($this->riyadh)->get($show)->assertOk()
            ->assertSee('data-live="plan-table"', false)->assertSee('data-live="flow-diagram"', false)
            ->assertSee('data-live="stage-summary-P001-S01"', false)->assertSee('liveForm(', false);

        $this->asOwnerIn($this->riyadh)->putJson($url, ['name' => ['ar' => 'استلام الحليب الخام'], 'is_conditional' => '1'])
            ->assertOk()->assertExactJson(['message' => __('product_plans.flash.saved', ['branch' => $this->riyadh->name, 'code' => $this->product->code])]);

        $stage = collect($this->copy()->data['stages'])->firstWhere('code', 'P001-S01');
        $this->assertSame('استلام الحليب الخام', $stage['name']['ar']);
        $this->assertTrue($stage['cond']);
        $this->asOwnerIn($this->riyadh)->get($show)->assertSee('استلام الحليب الخام');

        // Validation errors come back per field; all-branches mode answers 409, not a redirect.
        $this->asOwnerIn($this->riyadh)->putJson($url, ['name' => ['ar' => '']])->assertUnprocessable()->assertJsonValidationErrors('name.ar');
        $this->asOwnerIn(null)->putJson($url, ['name' => ['ar' => 'مرحلة']])->assertStatus(409)->assertJson(['message' => __('product_plans.choose_branch')]);
    }

    public function test_hazards_and_limit_alternatives_are_edited_in_the_copy(): void
    {
        $owner = $this->asOwnerIn($this->riyadh);

        $owner->from(route('portal.product-plans.show', $this->product->code))
            ->post(route('portal.product-plans.hazards.store', [$this->product->code, 'P001-S02']), ['hazard' => 'LH-01'])
            ->assertSessionHasErrors(['hazard' => __('product_plans.hazards.duplicate')]);
        $this->assertNull($this->copy(), 'A rejected change does not copy the plan.');

        $owner->post(route('portal.product-plans.hazards.store', [$this->product->code, 'P001-S02']), ['hazard' => 'LH-02', 'severity' => 5, 'likelihood' => 4])->assertRedirect();
        $glass = collect($this->copy()->data['hazards'])->where('stage', 'P001-S02')->firstWhere('hazard', 'LH-02');
        $this->assertSame('CCP', $glass['cls'], '5 × 4 = 20 falls in the CCP band.');

        $owner->post(route('portal.product-plans.limits.store', [$this->product->code, 'P001-S02', 'LH-01']), [
            'operator' => 'range', 'target_value' => 63, 'value2' => 65, 'unit' => '°C', 'is_default' => '1',
            'option_label' => ['ar' => 'بسترة بطيئة'],
        ])->assertRedirect();

        $limits = collect($this->copy()->data['limits'])->where('card', '001-LC-0001')->keyBy('code');
        $this->assertSame(['001-LC-0001-1', '001-LC-0001-2'], $limits->keys()->sort()->values()->all());
        $this->assertTrue($limits['001-LC-0001-2']['def']);
        $this->assertFalse($limits['001-LC-0001-1']['def'], 'One default option per card.');

        $owner->delete(route('portal.product-plans.limits.destroy', [$this->product->code, '001-LC-0001-1']))->assertRedirect();
        $owner->delete(route('portal.product-plans.hazards.destroy', [$this->product->code, 'P001-S02', 'LH-01']))->assertRedirect();

        $plan = $this->copy()->data;
        $this->assertNull(collect($plan['hazards'])->where('stage', 'P001-S02')->firstWhere('hazard', 'LH-01'));
        $this->assertSame([], $plan['limits'], 'Deleting a hazard deletes its limits.');
    }

    public function test_a_copy_is_flagged_when_safora_changes_the_plan_and_restore_drops_it(): void
    {
        $this->asOwnerIn($this->riyadh)->put(route('portal.product-plans.stages.update', [$this->product->code, 'P001-S01']), ['name' => ['ar' => 'استلام الحليب']]);
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $this->product->code))->assertDontSee(__('product_plans.show.outdated'));

        $this->cookingHazard->update(['severity' => 4]);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.index'))->assertSee(__('product_plans.outdated_badge'));
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $this->product->code))->assertSee(__('product_plans.show.outdated'));

        $this->asOwnerIn($this->riyadh)->delete(route('portal.product-plans.restore', $this->product->code))
            ->assertRedirect(route('portal.product-plans.show', $this->product->code).'#plan-top');

        $this->assertNull($this->copy());
        $this->assertSame('plan_restored', $this->client->activityLogs()->latest('id')->value('event'));
    }

    public function test_all_branches_mode_is_read_only(): void
    {
        $this->asOwnerIn(null)->get(route('portal.product-plans.show', $this->product->code))
            ->assertOk()
            ->assertSee(__('product_plans.show.all_branches_note'))
            ->assertDontSee(route('portal.product-plans.stages.store', $this->product->code));

        $this->asOwnerIn(null)->post(route('portal.product-plans.stages.store', $this->product->code), ['name' => ['ar' => 'مرحلة']])
            ->assertRedirect(route('portal.product-plans.show', $this->product->code))
            ->assertSessionHas('error', __('product_plans.choose_branch'));
        $this->assertSame(0, BranchProductPlan::query()->count());
    }

    public function test_editing_needs_the_manage_permission_but_reading_does_not(): void
    {
        $roles = ClientRole::createDefaultsFor($this->client);
        $user = ClientUser::factory()->forBranch($this->riyadh, $roles['branch_user'])->create();

        $this->actingAs($user, 'client')->get(route('portal.product-plans.show', $this->product->code))
            ->assertOk()
            ->assertSee(__('product_plans.show.read_only'));
        $this->actingAs($user, 'client')->get(route('portal.plan-hazards.index'))->assertOk();

        $this->actingAs($user, 'client')->post(route('portal.product-plans.stages.store', $this->product->code), ['name' => ['ar' => 'مرحلة']])->assertForbidden();
        $this->actingAs($user, 'client')->delete(route('portal.product-plans.restore', $this->product->code))->assertForbidden();
        $this->assertSame(0, BranchProductPlan::query()->count());
    }

    public function test_plans_of_products_outside_the_company_branches_are_not_found(): void
    {
        $unused = Product::factory()->create(['code' => 'PRD-0002']);
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $unused->code))->assertNotFound();

        // Made by Jeddah only: not in view while Riyadh is open, and Riyadh cannot change it.
        $this->jeddah->products()->attach($unused);
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $unused->code))->assertNotFound();
        $this->asOwnerIn($this->riyadh)->post(route('portal.product-plans.stages.store', $unused->code), ['name' => ['ar' => 'مرحلة']])->assertNotFound();

        // Another company's branch product is invisible.
        $outsider = ClientUser::factory()->for(Client::factory()->active())->create();
        Subscription::factory()->for($outsider->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->actingAs($outsider, 'client')->get(route('portal.product-plans.show', $this->product->code))->assertNotFound();

        // Unknown stage / hazard / limit codes.
        $this->asOwnerIn($this->riyadh)->put(route('portal.product-plans.stages.update', [$this->product->code, 'P001-S99']), ['name' => ['ar' => 'x']])->assertNotFound();
        $this->asOwnerIn($this->riyadh)->delete(route('portal.product-plans.limits.destroy', [$this->product->code, 'NOPE-1']))->assertNotFound();
    }

    public function test_hazard_cards_follow_the_mockup_with_saudi_hazard_names_and_linked_products(): void
    {
        $salmonella = Hazard::factory()->create(['code' => 'HZ-B-001', 'group' => HazardGroup::Biological, 'name' => ['ar' => 'السالمونيلا', 'en' => 'Salmonella']]);
        $this->pathogens->saudiHazards()->attach($salmonella);

        $this->asOwnerIn($this->riyadh)->get(route('portal.plan-hazards.index'))->assertOk()
            ->assertSeeInOrder(['LH-01', HazardGroup::Biological->label(), 'ممرضات', 'Pathogens'])
            ->assertSee(__('product_plans.plan_hazards.legend'))
            ->assertSee('data-search="LH-01', false)
            ->assertSeeInOrder([__('product_plans.plan_hazards.saudi'), '(1)', 'السالمونيلا', 'HZ-B-001'])
            ->assertSee('CCP 1')->assertSee('OPRP 0')->assertSee('PRP 1')
            ->assertSee(__('product_plans.plan_hazards.show_links', ['stages' => 2, 'products' => 1]))
            ->assertSee(route('portal.product-plans.show', $this->product->code).'#stage-P001-S02');
    }

    public function test_hazards_control_points_and_limits_are_drawn_from_the_branch_plans(): void
    {
        $this->asOwnerIn($this->riyadh)->get(route('portal.plan-hazards.index'))
            ->assertOk()
            ->assertSee('ممرضات')
            ->assertSee('LH-01')
            ->assertDontSee('زجاج');

        $this->asOwnerIn($this->riyadh)->get(route('portal.plan-controls.index'))
            ->assertOk()
            ->assertSee('CCP-1')
            ->assertSee('البسترة');

        $this->asOwnerIn($this->riyadh)->get(route('portal.plan-limits.index'))
            ->assertOk()
            ->assertSee('001-LC-0001-1')
            ->assertSee('≥ 72 °C · ≥ 15 s')
            ->assertSee('< 72 °C');

        // They follow the branch copy once there is one.
        $this->asOwnerIn($this->riyadh)->delete(route('portal.product-plans.hazards.destroy', [$this->product->code, 'P001-S02', 'LH-01']));

        $this->asOwnerIn($this->riyadh)->get(route('portal.plan-controls.index'))->assertDontSee('CCP-1');
        $this->asOwnerIn($this->riyadh)->get(route('portal.plan-limits.index'))->assertDontSee('001-LC-0001-1');
    }

    public function test_limits_are_grouped_once_per_stage_with_its_counts(): void
    {
        StageCriticalLimit::factory()->for($this->cookingHazard)->create(['code' => '001-LC-0001-2', 'card' => '001-LC-0001', 'option_no' => 2]);

        $page = $this->asOwnerIn($this->riyadh)->get(route('portal.plan-limits.index'))->assertOk();

        $page->assertSeeInOrder(['id="limits-P001-S02"', '001-LC-0001-1', '001-LC-0001-2'], false)
            ->assertSee(__('product_plans.plan_limits.stage_counts', ['limits' => 2, 'hazards' => 1]))
            ->assertSee(route('portal.product-plans.show', $this->product->code).'#row-P001-S02-LH-01', false);
        $this->assertSame(1, substr_count($page->getContent(), 'id="limits-P001-S02"'), 'Both alternatives sit under one stage block.');
    }

    public function test_the_sidebar_lists_the_product_plan_screens(): void
    {
        $this->asOwnerIn($this->riyadh)->get(route('portal.home'))
            ->assertOk()
            ->assertSee(route('portal.product-plans.index'))
            ->assertSee(route('portal.plan-hazards.index'))
            ->assertSee(route('portal.plan-limits.index'));
    }
}
