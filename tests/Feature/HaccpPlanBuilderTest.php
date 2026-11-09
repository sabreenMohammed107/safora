<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Allergen;
use App\Enums\HaccpPlanStatus;
use App\Models\CcpReading;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlan;
use App\Models\HaccpPlanControl;
use App\Models\HaccpTeamMember;
use App\Models\Hazard;
use App\Models\HazardAnalysis;
use App\Models\Plan;
use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Models\Product;
use App\Models\ProductDescription;
use App\Models\RawMaterial;
use App\Models\Sector;
use App\Models\Subscription;
use App\Services\Haccp\HaccpPlanBuilder;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The HACCP plan builder: the 12 Codex steps computed from live data, the decision tree, CCP control
 * plans with library limit suggestions, monitoring readings checked against the limit, approval and
 * changes after it, the printable plan and infographic, and branch / company isolation.
 */
class HaccpPlanBuilderTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create();
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->product = Product::factory()->for(Sector::factory()->state(['key' => 'Dairy']))->create(['name' => ['ar' => 'لبن', 'en' => 'Laban']]);
        $this->branch->products()->attach($this->product);
    }

    private function asOwner(?ClientBranch $branch = null): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    private function plan(): HaccpPlan
    {
        return HaccpPlan::factory()->forBranch($this->branch)->for($this->product)->create();
    }

    private function flow(): ProcessFlow
    {
        return ProcessFlow::query()->firstOrCreate(
            ['branch_id' => $this->branch->id, 'product_id' => $this->product->id],
            ['client_id' => $this->client->id],
        );
    }

    /**
     * A hazard row on the plan's flow.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function row(array $attributes = []): HazardAnalysis
    {
        return HazardAnalysis::factory()->for($this->flow(), 'flow')->create($attributes);
    }

    /**
     * Everything the 12 steps need: team with leader, description, verified flow, one CCP with its full
     * control plan and one non-significant hazard (PRP without a decision).
     *
     * @return array{0: HaccpPlan, 1: HazardAnalysis}
     */
    private function completePlan(): array
    {
        $plan = $this->plan();
        HaccpTeamMember::factory()->forBranch($this->branch)->leader()->create(['name' => 'Leader Lina']);
        HaccpTeamMember::factory()->forBranch($this->branch)->create();

        $description = ProductDescription::factory()->forBranch($this->branch)->for($this->product)
            ->create(['intended_use' => 'Ready to drink', 'target_consumers' => 'General public']);
        $description->rawMaterials()->attach(RawMaterial::factory()->for($this->client)->withAllergens(Allergen::Milk)->create(), ['sort_order' => 1]);

        $flow = $this->flow();
        $step = ProcessStep::factory()->for($flow, 'flow')->create(['sequence' => 1, 'name' => ['ar' => 'البسترة', 'en' => 'Pasteurization']]);
        $flow->verify($this->owner);

        $ccp = $this->row(['process_step_id' => $step->id, 'severity' => 5, 'likelihood' => 4, 'decision' => 'CCP']);
        $this->row(['severity' => 2, 'likelihood' => 2]);
        HaccpPlanControl::factory()->for($plan, 'plan')->for($ccp, 'analysis')->create(['limit_text' => '≥ 72 °C / 15 s']);

        return [$plan, $ccp];
    }

    public function test_starting_a_plan_opens_one_plan_and_flow_per_branch_product(): void
    {
        $this->asOwner()->post(route('portal.haccp-plans.store'), ['product_id' => $this->product->id]);
        $plan = HaccpPlan::query()->sole();

        $this->post(route('portal.haccp-plans.store'), ['product_id' => $this->product->id])->assertRedirect(route('portal.haccp-plans.show', $plan));
        $this->assertSame([1, 1, HaccpPlanStatus::Draft], [HaccpPlan::count(), ProcessFlow::count(), $plan->status]);

        $this->post(route('portal.haccp-plans.store'), ['product_id' => Product::factory()->create()->id])->assertSessionHasErrors('product_id');
        $this->assertSame(1, HaccpPlan::count());
    }

    public function test_a_new_plan_has_none_of_the_12_steps_done(): void
    {
        $plan = $this->plan();

        $builder = app(HaccpPlanBuilder::class);
        $this->assertSame(array_fill_keys(HaccpPlanBuilder::STEPS, false), $builder->steps($builder->context($plan)));

        $this->asOwner()->get(route('portal.haccp-plans.show', $plan))->assertOk()->assertSee(__('haccp_plan.progress', ['done' => 0]));
    }

    public function test_a_complete_plan_has_every_step_done_and_can_be_approved(): void
    {
        [$plan] = $this->completePlan();

        $builder = app(HaccpPlanBuilder::class);
        $this->assertTrue($builder->isComplete($builder->steps($builder->context($plan))), 'A non-significant hazard without a decision counts as PRP.');

        $this->asOwner()->post(route('portal.haccp-plans.approve', $plan), ['approval_note' => 'Team review'])->assertRedirect(route('portal.haccp-plans.show', $plan));

        $plan->refresh();
        $this->assertSame([HaccpPlanStatus::Approved, 1, $this->owner->id, 'Team review'], [$plan->status, $plan->version, $plan->approved_by, $plan->approval_note]);
        $this->assertSame(now()->addYear()->toDateString(), $plan->review_due_on->toDateString());
    }

    public function test_an_incomplete_plan_cannot_be_approved(): void
    {
        $plan = $this->plan();

        $this->asOwner()->post(route('portal.haccp-plans.approve', $plan))
            ->assertSessionHasErrors(['approval_note' => __('haccp_plan.validation.incomplete')]);

        $this->assertSame(HaccpPlanStatus::Draft, $plan->fresh()->status);
    }

    public function test_a_missing_control_plan_field_keeps_its_step_open(): void
    {
        [$plan, $ccp] = $this->completePlan();
        $ccp->refresh();
        HaccpPlanControl::query()->where('hazard_analysis_id', $ccp->id)->update(['corrective_action' => null]);

        $builder = app(HaccpPlanBuilder::class);
        $steps = $builder->steps($builder->context($plan));

        $this->assertFalse($steps['corrective']);
        $this->assertTrue($steps['limits']);
    }

    public function test_the_decision_tree_sets_the_hazards_decision(): void
    {
        $plan = $this->plan();
        $row = $this->row(['severity' => 4, 'likelihood' => 3]);

        $this->asOwner()->put(route('portal.haccp-plans.decisions.update', [$plan, $row]), ['q1' => 'yes', 'q2' => 'no', 'q3' => 'yes', 'q4' => 'no']);
        $this->assertSame(['CCP', ['q1' => 'yes', 'q2' => 'no', 'q3' => 'yes', 'q4' => 'no']], [$row->fresh()->decision, $row->fresh()->decision_answers]);

        $this->put(route('portal.haccp-plans.decisions.update', [$plan, $row]), ['q1' => 'yes', 'q2' => 'no', 'q3' => 'yes', 'q4' => 'yes']);
        $this->assertSame('OPRP', $row->fresh()->decision);

        $this->put(route('portal.haccp-plans.decisions.update', [$plan, $row]), ['q1' => 'no']);
        $this->assertNull($row->fresh()->decision);
    }

    public function test_the_decision_tree_rejects_answers_other_than_yes_or_no(): void
    {
        $plan = $this->plan();
        $row = $this->row(['severity' => 4, 'likelihood' => 3]);

        $this->asOwner()->put(route('portal.haccp-plans.decisions.update', [$plan, $row]), ['q1' => 'maybe'])->assertSessionHasErrors('q1');
    }

    public function test_a_ccp_control_plan_is_saved_with_a_library_limit_and_a_team_member(): void
    {
        $plan = $this->plan();
        $row = $this->row(['severity' => 5, 'likelihood' => 4, 'decision' => 'CCP']);
        $limit = HaccpCriticalLimit::factory()->create();
        $member = HaccpTeamMember::factory()->forBranch($this->branch)->create();

        $this->asOwner()->put(route('portal.haccp-plans.controls.update', [$plan, $row]), [
            'critical_limit_id' => $limit->id, 'monitoring_what' => 'Temperature', 'monitoring_how' => 'Probe',
            'monitoring_frequency' => 'Hourly', 'responsible_member_id' => $member->id, 'corrective_action' => 'Hold', 'verification' => 'Weekly', 'records' => 'Log',
        ])->assertSessionHasNoErrors();

        $control = HaccpPlanControl::query()->sole();
        $this->assertSame([$plan->id, $limit->id, $member->id], [$control->haccp_plan_id, $control->critical_limit_id, $control->responsible_member_id]);
        $this->assertSame($limit->expression(), $control->limitDisplay());
    }

    public function test_a_prp_hazard_has_no_control_plan_and_the_responsible_must_be_of_the_branch(): void
    {
        $plan = $this->plan();
        $prp = $this->row(['severity' => 1, 'likelihood' => 1]);
        $ccp = $this->row(['severity' => 5, 'likelihood' => 4, 'decision' => 'CCP']);
        $outsider = HaccpTeamMember::factory()->forBranch(ClientBranch::factory()->for($this->client)->create())->create();

        $this->asOwner();
        $this->put(route('portal.haccp-plans.controls.update', [$plan, $prp]), ['limit_text' => 'x'])->assertNotFound();
        $this->put(route('portal.haccp-plans.controls.update', [$plan, $ccp]), ['responsible_member_id' => $outsider->id])->assertSessionHasErrors('responsible_member_id');

        $this->assertSame(0, HaccpPlanControl::count());
    }

    public function test_limits_of_the_products_sector_are_suggested_first(): void
    {
        $plan = $this->plan();
        $hazard = Hazard::factory()->create(['code' => 'HZ-B-901']);
        $row = $this->row(['hazard_id' => $hazard->id, 'decision' => 'CCP']);
        $otherSector = HaccpCriticalLimit::factory()->create(['code' => 'CL-0001', 'sector' => 'Beverages', 'hazard_code' => 'HZ-B-901']);
        $ownSector = HaccpCriticalLimit::factory()->create(['code' => 'CL-0002', 'sector' => 'Dairy', 'hazard_code' => 'HZ-B-901']);
        HaccpCriticalLimit::factory()->create(['code' => 'CL-0003', 'sector' => 'Dairy', 'hazard_code' => 'HZ-C-001']);

        $suggested = app(HaccpPlanBuilder::class)->suggestLimits($row, $plan->load('product.sector'));

        $this->assertSame([$ownSector->id, $otherSector->id], $suggested->pluck('id')->all());
    }

    public function test_readings_are_checked_against_the_limit_and_a_deviation_needs_a_corrective_action(): void
    {
        $plan = $this->plan();
        $row = $this->row(['decision' => 'CCP']);
        $control = HaccpPlanControl::factory()->for($plan, 'plan')->for($row, 'analysis')
            ->create(['critical_limit_id' => HaccpCriticalLimit::factory()->create()->id]);

        $this->asOwner();
        $this->post(route('portal.haccp-plans.readings.store', [$plan, $control]), ['value' => '3.5'])->assertSessionHasNoErrors();
        $this->post(route('portal.haccp-plans.readings.store', [$plan, $control]), ['value' => '6'])
            ->assertSessionHasErrors(['corrective_action' => __('haccp_plan.validation.corrective_required')]);
        $this->post(route('portal.haccp-plans.readings.store', [$plan, $control]), ['value' => '6', 'corrective_action' => 'Moved to backup chiller'])->assertSessionHasNoErrors();

        $this->assertSame([true, false], CcpReading::query()->orderBy('id')->pluck('within_limit')->all());
        $this->assertSame($this->owner->id, CcpReading::query()->latest('id')->value('recorded_by'));
    }

    public function test_a_reading_cannot_be_recorded_on_another_plans_control(): void
    {
        $plan = $this->plan();
        $foreignControl = HaccpPlanControl::factory()->create();

        $this->asOwner()->post(route('portal.haccp-plans.readings.store', [$plan, $foreignControl]), ['value' => '3'])->assertNotFound();

        $this->assertSame(0, CcpReading::count());
    }

    public function test_changes_after_approval_are_flagged(): void
    {
        [$plan] = $this->completePlan();
        $this->asOwner()->post(route('portal.haccp-plans.approve', $plan));
        $this->get(route('portal.haccp-plans.show', $plan))->assertDontSee(__('haccp_plan.changed_since_approval'));

        $this->travel(5)->minutes();
        HaccpTeamMember::query()->where('name', 'Leader Lina')->firstOrFail()->update(['qualification' => 'HACCP level 4']);

        $this->get(route('portal.haccp-plans.show', $plan))->assertSee(__('haccp_plan.changed_since_approval'));
    }

    public function test_the_printed_plan_and_infographic_show_the_ccp_and_allergens(): void
    {
        [$plan] = $this->completePlan();

        $this->asOwner();
        $this->get(route('portal.haccp-plans.print', $plan))->assertOk()->assertSee('Leader Lina')->assertSee('≥ 72 °C / 15 s')->assertSee(Allergen::Milk->label());
        $this->get(route('portal.haccp-plans.infographic', $plan))->assertOk()->assertSee('CCP-1')->assertSee('≥ 72 °C / 15 s')->assertSee(Allergen::Milk->label());
    }

    public function test_plans_of_another_branch_or_company_are_not_found(): void
    {
        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $otherBranchPlan = HaccpPlan::factory()->forBranch($otherBranch)->for($this->product)->create();
        $foreignPlan = HaccpPlan::factory()->create();

        $this->asOwner();

        foreach ([$otherBranchPlan, $foreignPlan] as $plan) {
            $this->get(route('portal.haccp-plans.show', $plan))->assertNotFound();
            $this->get(route('portal.haccp-plans.infographic', $plan))->assertNotFound();
            $this->post(route('portal.haccp-plans.approve', $plan))->assertNotFound();
        }

        $this->assertSame(HaccpPlanStatus::Draft, $foreignPlan->fresh()->status);
    }

    public function test_a_hazard_of_another_product_cannot_be_decided_under_this_plan(): void
    {
        $plan = $this->plan();
        $otherFlow = ProcessFlow::factory()->forBranch($this->branch)->for(Product::factory())->create();
        $row = HazardAnalysis::factory()->for($otherFlow, 'flow')->create();

        $this->asOwner()->put(route('portal.haccp-plans.decisions.update', [$plan, $row]), ['q1' => 'yes', 'q2' => 'yes'])->assertNotFound();

        $this->assertNull($row->fresh()->decision);
    }

    public function test_a_user_without_the_haccp_plans_permission_is_forbidden(): void
    {
        $branchUser = ClientUser::factory()->forBranch($this->branch, ClientRole::createDefaultsFor($this->client)['branch_user'])->create();

        $this->actingAs($branchUser, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.haccp-plans.index'))
            ->assertForbidden();
    }
}
