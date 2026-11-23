<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ControlClass;
use App\Enums\HaccpModule;
use App\Enums\ProgramStatus;
use App\Enums\SectorSource;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\HaccpBranchLink;
use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanTemplate;
use App\Models\HaccpRecord;
use App\Models\HaccpSeedMark;
use App\Models\HaccpTraceTemplate;
use App\Models\Plan;
use App\Models\Sector;
use App\Models\Subscription;
use App\Services\Haccp\LibrarySchema;
use App\Services\PortalSession;
use Database\Seeders\HaccpLibrarySeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Linking the HACCP libraries to a branch and working in the linked modules (Sprint 8): sector
 * filtering, the 13-section plan filled from its template once per branch, branch isolation, automatic
 * limit checks, open deviations and the module permissions.
 */
class BranchModulesTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branchA;

    private ClientBranch $branchB;

    private ClientUser $owner;

    private ClientUser $branchUser;

    private HaccpPlanTemplate $poultry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlanSeeder::class, HaccpLibrarySeeder::class]);
        $this->client = Client::factory()->active()->create();
        $this->branchA = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->branchB = ClientBranch::factory()->for($this->client)->create(['name' => 'Jeddah']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->branchUser = ClientUser::factory()->forBranch($this->branchA, ClientRole::createDefaultsFor($this->client)['branch_user'])->create();

        // The seeded library names prototype sectors; they map to the workbook sectors (SEC-07, SEC-02).
        foreach (['Meat/Poultry', 'Dairy'] as $legacyKey) {
            $this->client->extraSectors()->attach(Sector::factory()->create(['key' => SectorSeeder::key($legacyKey)]), ['source' => SectorSource::Granted]);
        }

        $this->poultry = HaccpPlanTemplate::where('key', 'poultry')->firstOrFail();
    }

    private function asOwnerIn(ClientBranch|string $branch): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $branch instanceof ClientBranch ? $branch->id : $branch]);
    }

    /**
     * An auto-checked limit (≤ 4 °C) and a CCP on it, in an allowed sector.
     *
     * @return array{0: HaccpCriticalLimit, 1: HaccpControlPoint}
     */
    private function chilledPoint(): array
    {
        $limit = HaccpCriticalLimit::factory()->create(['code' => 'CL-9001', 'sector' => SectorSeeder::key('Dairy')]);
        $point = HaccpControlPoint::create([
            'code' => 'CP-9001', 'control_class' => ControlClass::Ccp, 'critical_limit_id' => $limit->id,
            'step' => ['ar' => 'التخزين'], 'monitoring' => [], 'status' => ProgramStatus::Active,
        ]);

        return [$limit, $point];
    }

    public function test_library_rows_are_offered_only_for_allowed_sectors(): void
    {
        $this->asOwnerIn($this->branchA)->get(route('portal.haccp.index', HaccpModule::Plan))
            ->assertOk()->assertSee($this->poultry->name)->assertDontSee(HaccpPlanTemplate::where('key', 'legumes')->first()->name);

        $legumes = HaccpPlanTemplate::where('key', 'legumes')->first();
        $this->post(route('portal.haccp.link', [HaccpModule::Plan, $legumes]))->assertNotFound();
        $this->assertSame(0, HaccpBranchLink::count());

        $this->get(route('portal.haccp.index', HaccpModule::Trace))->assertOk()->assertSee('TR-PMK-001')->assertDontSee('TR-WTR-001');
    }

    public function test_linking_a_plan_fills_its_sections_once_per_branch(): void
    {
        $this->asOwnerIn($this->branchA)->post(route('portal.haccp.link', [HaccpModule::Plan, $this->poultry]))
            ->assertSessionHas('status');

        $records = HaccpRecord::query()->where('branch_id', $this->branchA->id)->where('module', HaccpModule::Plan)->get();
        $this->assertGreaterThan(0, $records->count());
        $this->assertSame(count($this->poultry->flow), $records->where('section', 'flow')->count());
        $this->assertSame(count($this->poultry->ccps), $records->where('section', 'ccp')->count());
        $this->assertSame(0, $records->where('section', 'monitor')->count());
        $this->assertSame(1, $records->where('section', 'flow')->where('data.no', 1)->count());
        $this->assertContains($records->where('section', 'flow')->first()->data['control'], ['PRP', 'OPRP', 'CCP']);
        $this->assertSame($this->poultry->doc_no, $records->where('section', 'doc')->first()->data['value']);

        // All 13 sections open; the branch edits its own copy.
        foreach (array_keys(LibrarySchema::PLAN_SECTIONS) as $section) {
            $this->get(route('portal.haccp.show', [HaccpModule::Plan, $this->poultry, $section]))->assertOk();
        }

        // Unlinking keeps the records, and linking again does not fill a second time.
        $count = HaccpRecord::count();
        $this->delete(route('portal.haccp.unlink', [HaccpModule::Plan, $this->poultry]));
        $this->get(route('portal.haccp.show', [HaccpModule::Plan, $this->poultry]))->assertRedirect(route('portal.haccp.index', HaccpModule::Plan));
        HaccpRecord::query()->where('section', 'flow')->delete();
        $this->post(route('portal.haccp.link', [HaccpModule::Plan, $this->poultry]));
        $this->assertSame($count - count($this->poultry->flow), HaccpRecord::count());
        $this->assertSame(11, HaccpSeedMark::where('branch_id', $this->branchA->id)->count());
    }

    public function test_two_branches_keep_separate_links_and_records(): void
    {
        $this->asOwnerIn($this->branchA)->post(route('portal.haccp.link', [HaccpModule::Plan, $this->poultry]));
        $recordA = HaccpRecord::where('branch_id', $this->branchA->id)->where('section', 'product')->first();

        $this->asOwnerIn($this->branchB)->get(route('portal.haccp.show', [HaccpModule::Plan, $this->poultry]))->assertRedirect();
        $this->post(route('portal.haccp.link', [HaccpModule::Plan, $this->poultry]));
        $this->assertSame(
            HaccpRecord::where('branch_id', $this->branchA->id)->count(),
            HaccpRecord::where('branch_id', $this->branchB->id)->count(),
        );

        // Branch B cannot reach branch A's record, even through its own linked plan.
        $this->get(route('portal.haccp.records.edit', [HaccpModule::Plan, $this->poultry, 'product', $recordA]))->assertNotFound();
        $this->put(route('portal.haccp.records.update', [HaccpModule::Plan, $this->poultry, 'product', $recordA]), ['data' => ['item' => 'x', 'value' => 'y']])->assertNotFound();
        $this->assertNotSame('x', $recordA->refresh()->data['item']);

        // The owner's "all branches" view only compares.
        $this->asOwnerIn(PortalSession::ALL_BRANCHES)->get(route('portal.haccp.index', HaccpModule::Plan))->assertOk()->assertSee(trans_choice('modules.linked_branches', 2, ['count' => 2]));
        $this->post(route('portal.haccp.link', [HaccpModule::Plan, HaccpPlanTemplate::where('key', 'potato')->first()]))->assertRedirect(route('portal.prp.index'));
    }

    public function test_readings_are_checked_against_the_limit_automatically(): void
    {
        [$limit, $point] = $this->chilledPoint();
        $this->asOwnerIn($this->branchA)->post(route('portal.haccp.link', [HaccpModule::ControlPoint, $point]));
        $this->post(route('portal.haccp.link', [HaccpModule::CriticalLimit, $limit]));

        $reading = ['date' => '2026-11-04', 'time' => '08:00', 'value' => '6.5', 'ok' => 'pass', 'by' => 'Ali'];
        $this->post(route('portal.haccp.records.store', [HaccpModule::ControlPoint, $point, 'monitoring']), ['data' => $reading])
            ->assertRedirect(route('portal.haccp.show', [HaccpModule::ControlPoint, $point, 'monitoring']));
        $record = HaccpRecord::latest('id')->first();
        $this->assertSame('fail', $record->data['ok']);
        $this->assertTrue($record->open_nc);

        $this->post(route('portal.haccp.records.store', [HaccpModule::CriticalLimit, $limit, 'readings']), ['data' => [...$reading, 'value' => '3']]);
        $record = HaccpRecord::latest('id')->first();
        $this->assertSame('pass', $record->data['ok']);
        $this->assertSame(HaccpModule::CriticalLimit, $record->module);
        $this->assertSame('submitted', $record->status);

        // A section the module does not have is not found.
        $this->post(route('portal.haccp.records.store', [HaccpModule::CriticalLimit, $limit, 'monitoring']), ['data' => $reading])->assertNotFound();
    }

    public function test_a_deviation_stays_open_until_it_is_closed(): void
    {
        [, $point] = $this->chilledPoint();
        $this->asOwnerIn($this->branchA)->post(route('portal.haccp.link', [HaccpModule::ControlPoint, $point]));

        $deviation = ['date' => '2026-11-04', 'deviation' => 'الحرارة 7°C', 'status' => 'open'];
        $this->post(route('portal.haccp.records.store', [HaccpModule::ControlPoint, $point, 'deviation']), ['data' => $deviation]);
        $record = HaccpRecord::latest('id')->first();
        $this->assertTrue($record->open_nc);

        $this->put(route('portal.haccp.records.update', [HaccpModule::ControlPoint, $point, 'deviation', $record]), ['data' => [...$deviation, 'status' => 'closed']]);
        $this->assertFalse($record->refresh()->open_nc);
        $this->assertTrue($record->nonconforming);
    }

    public function test_module_access_follows_the_role_permissions(): void
    {
        [, $point] = $this->chilledPoint();
        $this->actingAs($this->branchUser, 'client');

        // branch_user: control point monitoring yes, HACCP plans and linking no.
        $this->get(route('portal.haccp.index', HaccpModule::Plan))->assertForbidden();
        $this->get(route('portal.haccp.index', HaccpModule::ControlPoint))->assertOk()->assertDontSee(__('modules.link', ['branch' => 'Riyadh']));
        $this->post(route('portal.haccp.link', [HaccpModule::ControlPoint, $point]))->assertForbidden();
        $this->get('/portal/haccp/unknown')->assertNotFound();

        HaccpBranchLink::create(['client_id' => $this->client->id, 'branch_id' => $this->branchA->id, 'type' => HaccpModule::ControlPoint, 'ref_id' => $point->id]);
        $this->get(route('portal.haccp.show', [HaccpModule::ControlPoint, $point]))->assertOk();
        $this->post(route('portal.haccp.records.store', [HaccpModule::ControlPoint, $point, 'monitoring']), ['data' => ['date' => '2026-11-04', 'value' => '2']])->assertRedirect();
        $record = HaccpRecord::latest('id')->first();
        $this->assertSame('draft', $record->status);
        $this->delete(route('portal.haccp.records.destroy', [HaccpModule::ControlPoint, $point, 'monitoring', $record]))->assertForbidden();
    }

    public function test_the_flow_diagram_is_saved_in_one_go_and_renumbered(): void
    {
        $this->asOwnerIn($this->branchA)->post(route('portal.haccp.link', [HaccpModule::Plan, $this->poultry]));
        $flow = fn () => HaccpRecord::query()->where('branch_id', $this->branchA->id)->where('section', 'flow')->get()->sortBy('data.no')->values();
        [$first, $second] = [$flow()[0], $flow()[1]];

        $this->get(route('portal.haccp.show', [HaccpModule::Plan, $this->poultry, 'flow']))->assertOk()->assertSee(__('modules.flow_diagram.save'));
        $this->get(route('portal.haccp.show', [HaccpModule::Plan, $this->poultry, 'flow', 'view' => 'table']))->assertOk()->assertDontSee(__('modules.flow_diagram.save'));

        // Second step renamed and moved first, a new step inserted, every other step removed.
        $steps = [
            ['id' => $second->id, 'data' => [...$second->data, 'step' => 'Washing', 'control' => 'CCP']],
            ['id' => null, 'data' => ['step' => 'Sorting', 'control' => 'PRP']],
            ['id' => $first->id, 'data' => $first->data],
        ];
        $this->put(route('portal.haccp.records.sync', [HaccpModule::Plan, $this->poultry, 'flow']), ['steps' => json_encode($steps)])
            ->assertRedirect(route('portal.haccp.show', [HaccpModule::Plan, $this->poultry, 'flow']))
            ->assertSessionHas('status', __('modules.flow_diagram.saved'));

        $saved = $flow();
        $this->assertSame(['Washing', 'Sorting', $first->data['step']], $saved->pluck('data.step')->all());
        $this->assertSame([1, 2, 3], $saved->pluck('data.no')->all());
        $this->assertSame('CCP', $saved[0]->data['control']);
        $this->assertSame($second->id, $saved[0]->id);

        // Another section's record cannot be pulled into the flow; other modules have no diagram.
        $product = HaccpRecord::where('branch_id', $this->branchA->id)->where('section', 'product')->first();
        $this->put(route('portal.haccp.records.sync', [HaccpModule::Plan, $this->poultry, 'flow']), ['steps' => json_encode([['id' => $product->id, 'data' => ['step' => 'x']]])])->assertNotFound();
        $this->put(route('portal.haccp.records.sync', [HaccpModule::Plan, $this->poultry, 'product']), ['steps' => '[]'])->assertNotFound();
        $this->put(route('portal.haccp.records.sync', [HaccpModule::Plan, $this->poultry, 'flow']), ['steps' => '{"a":1}'])->assertSessionHasErrors('steps');
        $this->assertCount(3, $flow());
    }

    public function test_inactive_library_rows_are_not_found(): void
    {
        $trace = HaccpTraceTemplate::where('code', 'TR-PMK-001')->first();
        $trace->update(['status' => ProgramStatus::Draft]);

        $this->asOwnerIn($this->branchA)->post(route('portal.haccp.link', [HaccpModule::Trace, 'TR-PMK-001']))->assertNotFound();
    }
}
