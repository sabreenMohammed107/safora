<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BranchTraceFile;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductTraceFile;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Traceability & recall in the portal (11_ClientCenter): one trace file per branch product, SAFORA's file
 * until the branch saves its own copy; the old plan builder screens are no longer in the menu.
 */
class PortalProductTraceTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $riyadh;

    private ClientBranch $jeddah;

    private ClientUser $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->riyadh = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->jeddah = ClientBranch::factory()->for($this->client)->create(['name' => 'Jeddah']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        $this->product = Product::factory()->create(['code' => 'PRD-0001', 'batch_code' => 'MLK', 'name' => ['ar' => 'حليب مبستر', 'en' => 'Pasteurised milk']]);
        $this->riyadh->products()->attach($this->product);
    }

    private function asOwnerIn(?ClientBranch $branch): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $branch?->id ?? PortalSession::ALL_BRANCHES]);
    }

    /**
     * @return array<string, list<array<string, string>>>
     */
    private function records(string $customer): array
    {
        return ['tr02' => [['batchCode' => 'MLK-1', 'customer' => $customer, 'city' => 'Riyadh', 'qty' => '10']], 'tr11' => [['item' => 'Check', 'yesNo' => 'yes']]];
    }

    public function test_menu_shows_the_current_haccp_screens_only(): void
    {
        $this->asOwnerIn($this->riyadh)->get(route('portal.home'))
            ->assertOk()
            ->assertSee(route('portal.product-trace.index'))
            ->assertSee(route('portal.product-plans.index'))
            ->assertDontSee(route('portal.haccp.index', 'trace'))
            ->assertDontSee(route('portal.haccp-plans.index'))
            ->assertDontSee(route('portal.process-flows.index'))
            ->assertDontSee(route('portal.hazard-analysis.index'))
            ->assertDontSee(route('portal.raw-materials.index'))
            ->assertDontSee(route('portal.branches.index'))
            ->assertDontSee(route('portal.team.index'))
            ->assertSee(__('portal.nav.iso_policy'))
            ->assertSee(__('portal.home.modules_heading'));

        $this->asOwnerIn($this->riyadh)->get(route('portal.account.edit'))
            ->assertOk()
            ->assertSee(route('portal.branches.create'))
            ->assertSee(route('portal.subscription'))
            ->assertSee('Riyadh');
    }

    public function test_list_shows_a_trace_file_per_branch_product(): void
    {
        $other = Product::factory()->create(['code' => 'PRD-0002', 'name' => ['ar' => 'عصير', 'en' => 'Juice']]);
        $this->jeddah->products()->attach($other);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-trace.index'))
            ->assertOk()
            ->assertSee('TR-PRD-0001')
            ->assertSee('حليب مبستر')
            ->assertDontSee('TR-PRD-0002');

        $this->asOwnerIn(null)->get(route('portal.product-trace.index'))
            ->assertOk()
            ->assertSee('TR-PRD-0001')
            ->assertSee('TR-PRD-0002');
    }

    public function test_file_starts_from_the_safora_file(): void
    {
        ProductTraceFile::factory()->for($this->product)->create(['notes' => 'SAFORA note', 'records' => $this->records('SAFORA customer')]);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-trace.show', $this->product->code))
            ->assertOk()
            ->assertSee('SAFORA customer')
            ->assertSee(__('trace.portal.from_safora'));
    }

    public function test_first_save_keeps_a_branch_copy_and_restore_drops_it(): void
    {
        ProductTraceFile::factory()->for($this->product)->create(['notes' => 'SAFORA note', 'records' => $this->records('SAFORA customer')]);

        $this->asOwnerIn($this->riyadh)
            ->putJson(route('portal.product-trace.update', $this->product->code), ['notes' => 'Branch note', 'records' => $this->records('Branch customer') + ['unknown' => [['x' => 'y']]]])
            ->assertOk()
            ->assertJsonPath('trace.branchCopy', true)
            ->assertJsonPath('trace.records.tr02.0.customer', 'Branch customer');

        $copy = BranchTraceFile::query()->sole();
        $this->assertSame($this->riyadh->id, $copy->branch_id);
        $this->assertSame($this->client->id, $copy->client_id);
        $this->assertSame($this->owner->id, $copy->updated_by);
        $this->assertArrayNotHasKey('unknown', $copy->records);
        $this->assertSame('SAFORA customer', ProductTraceFile::query()->sole()->records['tr02'][0]['customer']);
        $this->assertDatabaseHas('activity_logs', ['client_id' => $this->client->id, 'event' => 'trace_copied']);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-trace.show', $this->product->code))->assertSee('Branch customer');

        $this->asOwnerIn($this->riyadh)->delete(route('portal.product-trace.destroy', $this->product->code))
            ->assertRedirect(route('portal.product-trace.show', $this->product->code));

        $this->assertDatabaseCount('branch_trace_files', 0);
        $this->assertDatabaseHas('activity_logs', ['client_id' => $this->client->id, 'event' => 'trace_restored']);
    }

    public function test_all_branches_and_other_branches_are_read_only(): void
    {
        $this->jeddah->products()->attach(Product::factory()->create(['code' => 'PRD-0009']));

        $this->asOwnerIn(null)->get(route('portal.product-trace.show', $this->product->code))->assertOk()->assertSee(__('trace.portal.read_only'));
        $this->asOwnerIn(null)->putJson(route('portal.product-trace.update', $this->product->code), ['records' => $this->records('X')])->assertStatus(422);
        $this->asOwnerIn($this->jeddah)->get(route('portal.product-trace.show', $this->product->code))->assertNotFound();
        $this->asOwnerIn($this->jeddah)->putJson(route('portal.product-trace.update', $this->product->code), ['records' => $this->records('X')])->assertNotFound();

        $this->assertDatabaseCount('branch_trace_files', 0);
    }

    public function test_another_companys_branch_copy_is_never_shown(): void
    {
        $otherClient = Client::factory()->active()->create();
        $otherBranch = ClientBranch::factory()->for($otherClient)->create();
        BranchTraceFile::query()->create(['client_id' => $otherClient->id, 'branch_id' => $otherBranch->id, 'product_id' => $this->product->id, 'notes' => '', 'records' => $this->records('Other company')]);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-trace.show', $this->product->code))->assertOk()->assertDontSee('Other company');
    }

    public function test_trace_needs_the_trace_module_in_the_plan(): void
    {
        $this->client->subscription->plan->modules()->where('module_key', 'trace')->delete();

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-trace.index'))->assertForbidden();
    }

    public function test_admin_support_account_edits_are_attributed_to_the_admin(): void
    {
        $admin = Admin::factory()->create(['name' => 'Support Sara']);
        $support = ClientUser::supportAccountFor($this->client, $admin);

        $this->actingAs($support, 'client')->withSession([PortalSession::BRANCH_KEY => $this->riyadh->id])
            ->get(route('portal.home'))
            ->assertOk()
            ->assertSee(route('portal.product-trace.index'))
            ->assertDontSee(route('portal.haccp-plans.index'));

        $this->actingAs($support, 'client')->withSession([PortalSession::BRANCH_KEY => $this->riyadh->id])
            ->putJson(route('portal.product-trace.update', $this->product->code), ['records' => $this->records('By admin')])
            ->assertOk();

        $this->assertSame($support->id, BranchTraceFile::query()->sole()->updated_by);
    }
}
