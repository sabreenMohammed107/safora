<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\HazardAnalysis;
use App\Models\HazardAssociation;
use App\Models\Plan;
use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Models\Subscription;
use App\Services\Haccp\HazardAnalysisService;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Process flow diagrams: opening a product's flow, adding / editing / moving / deleting steps with
 * rework loops, on-site verification that every change clears, and branch / company isolation.
 */
class ProcessFlowDiagramTest extends TestCase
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
        $this->product = Product::factory()->create();
        $this->branch->products()->attach($this->product);
    }

    private function asOwner(?ClientBranch $branch = null): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    /**
     * The product's flow in the branch with steps named as given (sequence 1, 2, …).
     */
    private function flowWithSteps(string ...$names): ProcessFlow
    {
        $flow = ProcessFlow::factory()->forBranch($this->branch)->for($this->product)->create();

        foreach ($names as $index => $name) {
            ProcessStep::factory()->for($flow, 'flow')->create(['sequence' => $index + 1, 'name' => ['ar' => $name, 'en' => $name]]);
        }

        return $flow;
    }

    /**
     * @return list<string>
     */
    private function stepNames(ProcessFlow $flow): array
    {
        return $flow->steps()->get()->map(fn (ProcessStep $step): string => $step->getTranslation('name', 'en'))->all();
    }

    public function test_drawing_a_diagram_opens_one_flow_per_branch_product(): void
    {
        $this->asOwner()->post(route('portal.process-flows.store'), ['product_id' => $this->product->id]);
        $flow = ProcessFlow::query()->sole();

        $this->post(route('portal.process-flows.store'), ['product_id' => $this->product->id])->assertRedirect(route('portal.process-flows.show', $flow));
        $this->assertSame(1, ProcessFlow::count());

        $this->post(route('portal.process-flows.store'), ['product_id' => Product::factory()->create()->id])->assertSessionHasErrors('product_id');
        $this->assertSame(1, ProcessFlow::count());
    }

    public function test_steps_are_added_in_order_with_inputs_and_a_rework_loop(): void
    {
        $flow = $this->flowWithSteps('Receiving', 'Sieving');
        $sieving = $flow->steps()->where('sequence', 2)->sole();
        $stepType = ProcessStepType::factory()->create();

        $this->asOwner()
            ->post(route('portal.process-flows.steps.store', $flow), [
                'name' => 'Metal detection', 'step_type_id' => $stepType->id, 'inputs' => 'Packed product', 'outputs' => 'Rejects', 'rework_to_step_id' => $sieving->id,
            ])
            ->assertRedirect(route('portal.process-flows.show', $flow));

        $step = $flow->steps()->where('sequence', 3)->sole();
        $this->assertSame(['Metal detection', 'Metal detection'], [$step->getTranslation('name', 'ar'), $step->getTranslation('name', 'en')]);
        $this->assertSame([$stepType->id, 'Packed product', $sieving->id], [$step->step_type_id, $step->inputs, $step->rework_to_step_id]);

        $this->get(route('portal.process-flows.show', $flow))->assertOk()->assertSee('Metal detection')->assertSee(__('flows.rework_label', ['sequence' => 2]), false);
    }

    public function test_a_rework_loop_must_point_to_another_step_of_the_same_flow(): void
    {
        $flow = $this->flowWithSteps('Receiving');
        $step = $flow->steps()->sole();
        $foreignStep = ProcessStep::factory()->create();

        $this->asOwner();
        $this->post(route('portal.process-flows.steps.store', $flow), ['name' => 'Cooking', 'rework_to_step_id' => $foreignStep->id])->assertSessionHasErrors('rework_to_step_id');
        $this->put(route('portal.process-flows.steps.update', [$flow, $step]), ['name' => 'Receiving', 'rework_to_step_id' => $step->id])->assertSessionHasErrors('rework_to_step_id');

        $this->assertSame(1, $flow->steps()->count());
    }

    public function test_moving_a_step_swaps_it_with_its_neighbour(): void
    {
        $flow = $this->flowWithSteps('Receiving', 'Cooking', 'Cooling');
        $cooling = $flow->steps()->where('sequence', 3)->sole();

        $this->asOwner()->patch(route('portal.process-flows.steps.move', [$flow, $cooling]), ['direction' => 'up']);
        $this->assertSame(['Receiving', 'Cooling', 'Cooking'], $this->stepNames($flow));

        $receiving = $flow->steps()->where('sequence', 1)->sole();
        $this->patch(route('portal.process-flows.steps.move', [$flow, $receiving]), ['direction' => 'up']);
        $this->assertSame(['Receiving', 'Cooling', 'Cooking'], $this->stepNames($flow));
    }

    public function test_deleting_a_step_renumbers_the_rest_and_removes_its_hazards(): void
    {
        $flow = $this->flowWithSteps('Receiving', 'Cooking', 'Cooling');
        $cooking = $flow->steps()->where('sequence', 2)->sole();
        $row = HazardAnalysis::factory()->for($flow, 'flow')->create(['process_step_id' => $cooking->id]);

        $this->asOwner()->delete(route('portal.process-flows.steps.destroy', [$flow, $cooking]))->assertRedirect(route('portal.process-flows.show', $flow));

        $this->assertSame(['Receiving', 'Cooling'], $this->stepNames($flow));
        $this->assertSame([1, 2], $flow->steps()->pluck('sequence')->all());
        $this->assertModelMissing($row);
    }

    public function test_verifying_records_who_and_raises_the_version_and_any_change_clears_it(): void
    {
        $flow = $this->flowWithSteps('Receiving', 'Cooking');

        $this->asOwner()
            ->post(route('portal.process-flows.verify', $flow), ['verification_note' => 'Walked the line with the team'])
            ->assertRedirect(route('portal.process-flows.show', $flow));

        $flow->refresh();
        $this->assertTrue($flow->isVerified());
        $this->assertSame([1, $this->owner->id, 'Walked the line with the team'], [$flow->version, $flow->verified_by, $flow->verification_note]);

        $this->post(route('portal.process-flows.steps.store', $flow), ['name' => 'Cooling']);
        $flow->refresh();
        $this->assertFalse($flow->isVerified());
        $this->assertSame(1, $flow->version);

        $this->post(route('portal.process-flows.verify', $flow));
        $this->assertSame(2, $flow->fresh()->version);
    }

    public function test_adding_steps_from_the_hazard_analysis_also_clears_the_verification(): void
    {
        $flow = $this->flowWithSteps('Receiving');
        $flow->verify($this->owner);
        $stepType = ProcessStepType::factory()->create();
        HazardAssociation::factory()->for($this->product->sector)->atStep($stepType)->create();

        app(HazardAnalysisService::class)->flowFor($this->branch, $this->product, [$stepType->id]);

        $this->assertFalse($flow->fresh()->isVerified());
    }

    public function test_an_empty_diagram_cannot_be_verified(): void
    {
        $flow = $this->flowWithSteps();

        $this->asOwner()->post(route('portal.process-flows.verify', $flow))->assertSessionHasErrors('verification_note');

        $this->assertFalse($flow->fresh()->isVerified());
    }

    public function test_flows_of_another_branch_or_company_are_not_found(): void
    {
        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $otherBranch->products()->attach($this->product);
        $otherBranchFlow = ProcessFlow::factory()->forBranch($otherBranch)->for($this->product)->create();
        $foreignFlow = ProcessFlow::factory()->create();
        $foreignStep = ProcessStep::factory()->for($foreignFlow, 'flow')->create(['sequence' => 1]);

        $this->asOwner();

        foreach ([$otherBranchFlow, $foreignFlow] as $flow) {
            $this->get(route('portal.process-flows.show', $flow))->assertNotFound();
            $this->post(route('portal.process-flows.steps.store', $flow), ['name' => 'Intruder'])->assertNotFound();
            $this->post(route('portal.process-flows.verify', $flow))->assertNotFound();
        }

        $this->delete(route('portal.process-flows.steps.destroy', [$foreignFlow, $foreignStep]))->assertNotFound();
        $this->assertModelExists($foreignStep);
        $this->assertSame(0, $otherBranchFlow->steps()->count());
    }

    public function test_a_step_only_opens_under_its_own_flow(): void
    {
        $flow = $this->flowWithSteps('Receiving');
        $otherFlow = ProcessFlow::factory()->forBranch($this->branch)->for(Product::factory())->create();
        $otherStep = ProcessStep::factory()->for($otherFlow, 'flow')->create(['sequence' => 1]);

        $this->asOwner()->delete(route('portal.process-flows.steps.destroy', [$flow, $otherStep]))->assertNotFound();

        $this->assertModelExists($otherStep);
    }

    public function test_a_user_without_the_haccp_plans_permission_is_forbidden(): void
    {
        $branchUser = ClientUser::factory()->forBranch($this->branch, ClientRole::createDefaultsFor($this->client)['branch_user'])->create();

        $this->actingAs($branchUser, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.process-flows.index'))
            ->assertForbidden();
    }
}
