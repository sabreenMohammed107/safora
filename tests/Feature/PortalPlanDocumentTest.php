<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\BranchPlanDocument;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\GeneralHazard;
use App\Models\HaccpPlanRef;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductPlanDetail;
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
 * «بيانات الخطة» in the portal (11_ClientCenter): the plan document of a branch product, the same sections as the
 * admin's. Its stages, hazards and limits are the branch's plan; the document control, description, raw materials
 * and site tables (team, PRP matrix, verification) are SAFORA's until the branch saves its own copy.
 */
class PortalPlanDocumentTest extends TestCase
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

        $this->seed([PlanSeeder::class, RiskClassRuleSeeder::class]);
        $this->client = Client::factory()->active()->create();
        $this->riyadh = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->jeddah = ClientBranch::factory()->for($this->client)->create(['name' => 'Jeddah']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        $this->product = Product::factory()->create(['code' => 'PRD-0001', 'batch_code' => 'MLK', 'name' => ['ar' => 'حليب مبستر', 'en' => 'Pasteurised milk']]);
        $stage = ProductStage::factory()->for($this->product)->create(['code' => 'P001-S01', 'sequence' => 1, 'name' => ['ar' => 'البسترة']]);
        $hazard = StageHazard::factory()->for($stage, 'stage')->for(GeneralHazard::factory()->create(['code' => 'LH-01', 'name' => ['ar' => 'ممرضات']]))
            ->create(['severity' => 5, 'likelihood' => 3, 'plan_class' => StageHazardClass::Ccp]);
        StageCriticalLimit::factory()->for($hazard)->create(['code' => '001-LC-0001-1', 'card' => '001-LC-0001', 'option_no' => 1]);

        ProductPlanDetail::query()->create(['product_id' => $this->product->id, 'version' => '01', 'doc_status' => 'مسودة SAFORA']);
        HaccpPlanRef::query()->create(['key' => 'team', 'data' => [['role' => ['ar' => 'قائد الفريق'], 'title' => ['ar' => 'مدير الجودة']]]]);
        HaccpPlanRef::query()->create(['key' => 'prp', 'data' => [['name' => ['ar' => 'النظافة'], 'controls' => ['ar' => 'تنظيف يومي'], 'frequency' => ['ar' => 'يومي']]]]);
        HaccpPlanRef::query()->create(['key' => 'verify', 'data' => [['type' => ['ar' => 'تحقق'], 'activity' => ['ar' => 'مراجعة السجلات']]]]);

        $this->riyadh->products()->attach($this->product);
    }

    private function asOwnerIn(?ClientBranch $branch): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $branch?->id ?? PortalSession::ALL_BRANCHES]);
    }

    /**
     * The page's payload with the branch's own data.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'version' => '03', 'issueDate' => '2026-12-24', 'reviewCycle' => 'سنوي', 'scope' => 'خط الحليب', 'docStatus' => 'معتمدة من مدير المصنع',
            'product' => [['item' => 'shelf_life', 'value' => '7 أيام مبرد', 'custom' => false]],
            'raw' => [['key' => '', 'name' => 'حليب خام', 'role' => 'main', 'pct' => 100, 'allergens' => ['M'], 'halal' => false]],
            'refs' => [
                'team' => [['role' => 'قائد الفريق', 'title' => 'م. سارة القحطاني'], ['role' => 'عضو', 'title' => 'فهد']],
                'prp' => [['name' => 'النظافة', 'controls' => 'تنظيف بالبخار', 'frequency' => 'كل وردية', 'owner' => 'مشرف الإنتاج', 'record' => 'SAN-01']],
                'verify' => [],
            ],
            // Sent by the page but never saved from here: the plan page owns them.
            'flow' => [['code' => 'P001-S01', 'name' => 'تغيير', 'cond' => false]],
        ];
    }

    private function copy(?ClientBranch $branch = null): ?BranchPlanDocument
    {
        return BranchPlanDocument::query()->where('branch_id', ($branch ?? $this->riyadh)->id)->where('product_id', $this->product->id)->first();
    }

    public function test_the_plan_page_links_to_the_plan_document(): void
    {
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.show', $this->product->code))
            ->assertOk()
            ->assertSee(route('portal.product-plans.document', $this->product->code))
            ->assertSee(__('product_plans.document.open'));

        // And straight from the plan cards.
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.index'))
            ->assertOk()
            ->assertSee(route('portal.product-plans.document', $this->product->code))
            ->assertSee(__('product_plans.document.open_hint'));
    }

    public function test_the_branch_reads_the_safora_document_with_its_plan(): void
    {
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.document', $this->product->code))
            ->assertOk()
            ->assertSee(__('product_plans.document.safora_document'))
            ->assertSee('مسودة SAFORA')
            ->assertSee('مدير الجودة')
            ->assertSee('البسترة')
            ->assertSee('≥ 72 °C · ≥ 15 s')
            ->assertSee(__('product_plans.document.edit'));

        $this->assertNull($this->copy());
    }

    public function test_saving_keeps_a_branch_copy_and_leaves_safora_untouched(): void
    {
        $this->asOwnerIn($this->riyadh)->putJson(route('portal.product-plans.document.update', $this->product->code), $this->payload())
            ->assertOk()
            ->assertJsonPath('plan.version', '03')
            ->assertJsonPath('plan.refs.team.0.title', 'م. سارة القحطاني')
            ->assertJsonPath('plan.flow.0.name', 'البسترة');

        $copy = $this->copy();
        $this->assertNotNull($copy);
        $this->assertSame('معتمدة من مدير المصنع', $copy->data['docStatus']);
        $this->assertSame(['shelf_life' => '7 أيام مبرد'], $copy->data['description']);
        $this->assertSame('حليب خام', $copy->data['raw'][0]['name']);
        $this->assertCount(2, $copy->data['refs']['team']);
        $this->assertSame('SAN-01', $copy->data['refs']['prp'][0]['record']);
        $this->assertSame('plan_document_copied', $this->client->activityLogs()->latest('id')->value('event'));

        // SAFORA's document and the product's stages did not change.
        $this->assertSame('01', $this->product->planDetail()->value('version'));
        $this->assertSame('البسترة', ProductStage::query()->where('code', 'P001-S01')->first()->name);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.document', $this->product->code))
            ->assertSee(__('product_plans.document.branch_copy', ['branch' => 'Riyadh']))
            ->assertSee('م. سارة القحطاني');

        // Another branch still reads SAFORA's document.
        $this->jeddah->products()->attach($this->product);
        $this->asOwnerIn($this->jeddah)->get(route('portal.product-plans.document', $this->product->code))
            ->assertSee('مسودة SAFORA')
            ->assertDontSee('م. سارة القحطاني');
    }

    public function test_the_document_shows_the_branch_plan_copy(): void
    {
        $this->asOwnerIn($this->riyadh)->put(route('portal.product-plans.stages.update', [$this->product->code, 'P001-S01']), ['name' => ['ar' => 'بسترة الحليب']]);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.document', $this->product->code))
            ->assertSee('بسترة الحليب');
    }

    public function test_a_copy_is_flagged_when_safora_changes_the_document_and_restore_drops_it(): void
    {
        $this->asOwnerIn($this->riyadh)->putJson(route('portal.product-plans.document.update', $this->product->code), $this->payload())->assertOk();
        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.document', $this->product->code))->assertDontSee(__('product_plans.document.outdated'));

        $this->product->planDetail()->update(['version' => '02']);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.document', $this->product->code))->assertSee(__('product_plans.document.outdated'));

        $this->asOwnerIn($this->riyadh)->delete(route('portal.product-plans.document.restore', $this->product->code))
            ->assertRedirect(route('portal.product-plans.document', $this->product->code));

        $this->assertNull($this->copy());
        $this->assertSame('plan_document_restored', $this->client->activityLogs()->latest('id')->value('event'));
    }

    public function test_all_branches_mode_is_read_only(): void
    {
        $this->asOwnerIn(null)->get(route('portal.product-plans.document', $this->product->code))
            ->assertOk()
            ->assertSee(__('product_plans.document.all_branches_note'))
            ->assertDontSee(__('product_plans.document.edit'));

        $this->asOwnerIn(null)->putJson(route('portal.product-plans.document.update', $this->product->code), $this->payload())->assertStatus(409);
        $this->assertSame(0, BranchPlanDocument::query()->count());
    }

    public function test_editing_needs_the_manage_permission_but_reading_does_not(): void
    {
        $roles = ClientRole::createDefaultsFor($this->client);
        $user = ClientUser::factory()->forBranch($this->riyadh, $roles['branch_user'])->create();

        $this->actingAs($user, 'client')->get(route('portal.product-plans.document', $this->product->code))
            ->assertOk()
            ->assertSee(__('product_plans.document.read_only'));

        $this->actingAs($user, 'client')->putJson(route('portal.product-plans.document.update', $this->product->code), $this->payload())->assertForbidden();
        $this->assertSame(0, BranchPlanDocument::query()->count());
    }

    public function test_a_product_outside_the_company_branches_is_not_found(): void
    {
        $other = Product::factory()->create(['code' => 'PRD-0002']);

        $this->asOwnerIn($this->riyadh)->get(route('portal.product-plans.document', $other->code))->assertNotFound();
    }

    public function test_the_admin_plan_document_still_renders(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.haccp.product-plans.show', $this->product->code))
            ->assertOk()
            ->assertSee('مدير الجودة')
            ->assertDontSee(__('product_plans.document.structure_note'));
    }
}
