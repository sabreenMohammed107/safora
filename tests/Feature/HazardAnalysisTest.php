<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SectorSource;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Hazard;
use App\Models\HazardAnalysis;
use App\Models\HazardAssociation;
use App\Models\Plan;
use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Models\Sector;
use App\Models\Subscription;
use App\Services\Haccp\HazardAnalysisService;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * A branch's hazard analysis: pre-filling the checklist from the hazard associations of the product's
 * sector (product-specific first, step types matched to flow steps), re-running without losing edits,
 * and the portal screens with their branch / company isolation and permissions.
 */
class HazardAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    private Sector $sector;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create();
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        $this->sector = Sector::factory()->create();
        $this->client->extraSectors()->attach($this->sector, ['source' => SectorSource::Granted]);
        $this->product = Product::factory()->for($this->sector)->create();
        $this->branch->products()->attach($this->product);
    }

    private function service(): HazardAnalysisService
    {
        return app(HazardAnalysisService::class);
    }

    /**
     * The branch's flow for the product, with one step per given type (in order).
     */
    private function flowWith(ProcessStepType ...$stepTypes): ProcessFlow
    {
        return $this->service()->flowFor($this->branch, $this->product, array_map(fn (ProcessStepType $type): int => $type->id, $stepTypes));
    }

    private function prefill(ProcessFlow $flow): int
    {
        return $this->service()->prefillForBranchProduct($this->branch, $this->product, $flow, $this->owner);
    }

    private function asOwner(?ClientBranch $branch = null): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    public function test_prefill_adds_sector_hazards_to_the_flow_and_to_steps_of_their_type(): void
    {
        [$receiving, $pasteurization, $cooling] = ProcessStepType::factory()->count(3)->create();
        $wholeProcess = HazardAssociation::factory()->for($this->sector)->create();
        $atPasteurization = HazardAssociation::factory()->for($this->sector)->atStep($pasteurization)->create();
        HazardAssociation::factory()->for($this->sector)->atStep($cooling)->create();
        $flow = $this->flowWith($receiving, $pasteurization);

        $this->assertSame(2, $this->prefill($flow));

        $rows = $flow->analyses()->get();
        $this->assertNull($rows->firstWhere('hazard_id', $wholeProcess->hazard_id)->process_step_id);
        $this->assertSame(
            $flow->steps()->where('step_type_id', $pasteurization->id)->value('id'),
            $rows->firstWhere('hazard_id', $atPasteurization->hazard_id)->process_step_id,
        );
        $this->assertTrue($rows->every(fn (HazardAnalysis $row): bool => $row->client_id === $this->client->id && $row->branch_id === $this->branch->id));
    }

    public function test_prefill_copies_the_association_defaults_and_falls_back_to_the_hazard_severity(): void
    {
        $rated = HazardAssociation::factory()->for($this->sector)->create(['default_severity' => 3, 'default_likelihood' => 4]);
        $unrated = HazardAssociation::factory()->for($this->sector)->for(Hazard::factory()->state(['typical_severity' => 5]))
            ->create(['default_severity' => null, 'default_likelihood' => null, 'typical_controls' => ['ar' => 'تبريد', 'en' => 'Chilling']]);
        app()->setLocale('en');
        $flow = $this->flowWith();

        $this->prefill($flow);

        $ratedRow = $flow->analyses()->where('hazard_id', $rated->hazard_id)->sole();
        $this->assertSame([3, 4, 12], [$ratedRow->severity, $ratedRow->likelihood, $ratedRow->score]);
        $this->assertSame($rated->id, $ratedRow->hazard_association_id);

        $unratedRow = $flow->analyses()->where('hazard_id', $unrated->hazard_id)->sole();
        $this->assertSame([5, null, null], [$unratedRow->severity, $unratedRow->likelihood, $unratedRow->score]);
        $this->assertSame('Chilling', $unratedRow->control_measures);
        $this->assertSame($this->owner->id, $unratedRow->created_by);
    }

    public function test_a_product_specific_association_takes_precedence_over_the_sector_one(): void
    {
        $hazard = Hazard::factory()->create();
        HazardAssociation::factory()->for($hazard)->for($this->sector)->create(['default_severity' => 2, 'default_likelihood' => 2]);
        $specific = HazardAssociation::factory()->for($hazard)->forProduct($this->product)->create(['default_severity' => 5, 'default_likelihood' => 3]);
        $flow = $this->flowWith();

        $this->assertSame(1, $this->prefill($flow));

        $row = $flow->analyses()->sole();
        $this->assertSame($specific->id, $row->hazard_association_id);
        $this->assertSame(15, $row->score);
    }

    public function test_prefill_ignores_other_sectors_other_products_and_deleted_hazards(): void
    {
        HazardAssociation::factory()->create();
        HazardAssociation::factory()->forProduct(Product::factory()->for($this->sector)->create())->create();
        HazardAssociation::factory()->for($this->sector)->create()->hazard->delete();

        $this->assertSame(0, $this->prefill($this->flowWith()));
    }

    public function test_a_step_type_used_twice_in_the_flow_gets_a_row_at_each_step(): void
    {
        $storage = ProcessStepType::factory()->create();
        HazardAssociation::factory()->for($this->sector)->atStep($storage)->create();
        $flow = $this->flowWith($storage);
        ProcessStep::factory()->for($flow, 'flow')->ofType($storage)->create(['sequence' => 2]);

        $this->assertSame(2, $this->prefill($flow));
        $this->assertSame(2, $flow->analyses()->distinct()->count('process_step_id'));
    }

    public function test_prefilling_again_adds_only_missing_hazards_and_keeps_the_teams_ratings(): void
    {
        $first = HazardAssociation::factory()->for($this->sector)->create();
        $flow = $this->flowWith();
        $this->prefill($flow);
        $flow->analyses()->sole()->update(['severity' => 1, 'likelihood' => 1, 'decision' => 'PRP']);
        HazardAssociation::factory()->for($this->sector)->create();

        $this->assertSame(1, $this->prefill($flow));

        $edited = $flow->analyses()->where('hazard_id', $first->hazard_id)->sole();
        $this->assertSame([1, 1, 'PRP'], [$edited->score, $edited->likelihood, $edited->decision]);
        $this->assertSame(2, $flow->analyses()->count());
    }

    public function test_prefill_refuses_a_flow_of_another_branch(): void
    {
        $otherFlow = ProcessFlow::factory()->forBranch(ClientBranch::factory()->for($this->client)->create())->for($this->product)->create();

        $this->expectException(InvalidArgumentException::class);

        $this->prefill($otherFlow);
    }

    public function test_flow_for_appends_only_new_step_types_in_order(): void
    {
        [$receiving, $cooking, $cooling] = ProcessStepType::factory()->count(3)->create();
        $this->flowWith($receiving, $cooking);

        $flow = $this->flowWith($cooking, $cooling);

        $this->assertSame([$receiving->id, $cooking->id, $cooling->id], $flow->steps()->pluck('step_type_id')->all());
        $this->assertSame([1, 2, 3], $flow->steps()->pluck('sequence')->all());
        $this->assertSame(1, ProcessFlow::count());
    }

    public function test_owner_prefills_a_branch_product_from_the_portal(): void
    {
        [$receiving, $pasteurization] = ProcessStepType::factory()->count(2)->create();
        $association = HazardAssociation::factory()->for($this->sector)->atStep($pasteurization)->create();

        $this->asOwner()
            ->post(route('portal.hazard-analysis.prefill'), ['product_id' => $this->product->id, 'step_types' => [$receiving->id, $pasteurization->id]])
            ->assertRedirect(route('portal.hazard-analysis.index'))
            ->assertSessionHas('status');

        $flow = ProcessFlow::query()->where('branch_id', $this->branch->id)->whereBelongsTo($this->product)->sole();
        $this->assertSame(2, $flow->steps()->count());
        $this->assertSame($association->hazard_id, $flow->analyses()->sole()->hazard_id);

        $this->get(route('portal.hazard-analysis.index'))->assertOk()->assertSee($association->hazard->code)->assertSee($this->product->name);
    }

    public function test_prefill_refuses_a_product_not_linked_to_the_open_branch(): void
    {
        $unlinked = Product::factory()->for($this->sector)->create();

        $this->asOwner()
            ->post(route('portal.hazard-analysis.prefill'), ['product_id' => $unlinked->id])
            ->assertSessionHasErrors('product_id');

        $this->assertSame(0, ProcessFlow::count());
    }

    public function test_the_team_rates_and_classifies_a_hazard(): void
    {
        $row = HazardAnalysis::factory()->for(ProcessFlow::factory()->forBranch($this->branch)->for($this->product), 'flow')->create();

        $this->asOwner()
            ->put(route('portal.hazard-analysis.update', $row), ['severity' => '5', 'likelihood' => '4', 'decision' => 'CCP', 'justification' => 'No later step removes it'])
            ->assertRedirect(route('portal.hazard-analysis.index'));

        $row->refresh();
        $this->assertSame([20, 'CCP', 'No later step removes it', $this->owner->id], [$row->score, $row->decision, $row->justification, $row->updated_by]);
    }

    public function test_ratings_outside_one_to_five_and_unknown_decisions_are_rejected(): void
    {
        $row = HazardAnalysis::factory()->for(ProcessFlow::factory()->forBranch($this->branch)->for($this->product), 'flow')->create();

        $this->asOwner()
            ->put(route('portal.hazard-analysis.update', $row), ['severity' => '6', 'likelihood' => '0', 'decision' => 'MAYBE'])
            ->assertSessionHasErrors(['severity', 'likelihood', 'decision']);

        $this->assertSame(8, $row->fresh()->score);
    }

    public function test_a_library_hazard_is_added_by_hand_once_per_step(): void
    {
        $flow = $this->flowWith(ProcessStepType::factory()->create());
        $step = $flow->steps()->sole();
        $hazard = Hazard::factory()->create(['typical_severity' => 3]);

        $this->asOwner()
            ->post(route('portal.hazard-analysis.store', $flow), ['hazard_id' => $hazard->id, 'process_step_id' => $step->id])
            ->assertSessionHasNoErrors();
        $this->post(route('portal.hazard-analysis.store', $flow), ['hazard_id' => $hazard->id, 'process_step_id' => $step->id])
            ->assertSessionHasErrors(['hazard_id' => __('hazards.validation.duplicate_row')]);

        $row = $flow->analyses()->sole();
        $this->assertSame([$step->id, 3], [$row->process_step_id, $row->severity]);
    }

    public function test_a_hazard_cannot_be_added_at_a_step_of_another_flow(): void
    {
        $flow = $this->flowWith();
        $foreignStep = ProcessStep::factory()->create();

        $this->asOwner()
            ->post(route('portal.hazard-analysis.store', $flow), ['hazard_id' => Hazard::factory()->create()->id, 'process_step_id' => $foreignStep->id])
            ->assertSessionHasErrors('process_step_id');

        $this->assertSame(0, HazardAnalysis::count());
    }

    public function test_a_row_is_removed_from_the_analysis(): void
    {
        $row = HazardAnalysis::factory()->for(ProcessFlow::factory()->forBranch($this->branch)->for($this->product), 'flow')->create();

        $this->asOwner()->delete(route('portal.hazard-analysis.destroy', $row))->assertRedirect(route('portal.hazard-analysis.index'));

        $this->assertModelMissing($row);
    }

    public function test_another_companys_analysis_is_not_found(): void
    {
        $foreignRow = HazardAnalysis::factory()->create();
        $foreignFlow = $foreignRow->flow;

        $this->asOwner();
        $this->put(route('portal.hazard-analysis.update', $foreignRow), ['severity' => '1'])->assertNotFound();
        $this->delete(route('portal.hazard-analysis.destroy', $foreignRow))->assertNotFound();
        $this->post(route('portal.hazard-analysis.store', $foreignFlow), ['hazard_id' => Hazard::factory()->create()->id])->assertNotFound();

        $this->assertModelExists($foreignRow);
        $this->assertSame(4, $foreignRow->fresh()->severity);
        $this->assertSame(1, $foreignFlow->analyses()->count());
        $this->get(route('portal.hazard-analysis.index'))->assertOk()->assertDontSee($foreignRow->hazard->code);
    }

    public function test_another_branchs_analysis_is_not_found_from_this_branch(): void
    {
        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $row = HazardAnalysis::factory()->for(ProcessFlow::factory()->forBranch($otherBranch)->for($this->product), 'flow')->create();

        $this->asOwner();
        $this->put(route('portal.hazard-analysis.update', $row), ['severity' => '1'])->assertNotFound();
        $this->delete(route('portal.hazard-analysis.destroy', $row))->assertNotFound();
        $this->post(route('portal.hazard-analysis.store', $row->flow), ['hazard_id' => Hazard::factory()->create()->id])->assertNotFound();

        $this->assertSame(4, $row->fresh()->severity);
        $this->get(route('portal.hazard-analysis.index'))->assertOk()->assertDontSee($row->hazard->code);
    }

    public function test_a_user_without_the_haccp_plans_permission_is_forbidden(): void
    {
        $branchUser = ClientUser::factory()->forBranch($this->branch, ClientRole::createDefaultsFor($this->client)['branch_user'])->create();

        $this->actingAs($branchUser, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.hazard-analysis.index'))
            ->assertForbidden();
    }
}
