<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\PlanModule;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin "plans & pricing" (edit only) and the portal's subscription & limits page.
 */
class PlansAndSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Plan $haccp;

    private Plan $iso;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->haccp = Plan::where('code', Plan::HACCP)->firstOrFail();
        $this->iso = Plan::where('code', Plan::ISO)->firstOrFail();
    }

    /**
     * @param  list<string>  $modules
     * @return array<string, mixed>
     */
    private function planPayload(array $modules, array $overrides = []): array
    {
        return [
            'name' => ['ar' => 'خطة الهاسب', 'en' => 'HACCP'],
            'price_monthly' => '120', 'price_annual' => '1300',
            'included_branches' => '2',
            'extra_branch_monthly' => '40', 'extra_branch_annual' => '450',
            'max_sites' => '', 'max_users' => '10',
            'modules' => $modules,
            ...$overrides,
        ];
    }

    public function test_plans_screen_requires_permission(): void
    {
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();

        $this->actingAs($viewer, 'admin')->get(route('admin.plans.index'))->assertForbidden();
        $this->put(route('admin.plans.update', $this->haccp), $this->planPayload(['prp']))->assertForbidden();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.plans.index'))
            ->assertOk()
            ->assertSee($this->haccp->code)
            ->assertSee($this->iso->code);
    }

    public function test_admin_edits_prices_limits_and_modules(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->put(route('admin.plans.update', $this->haccp), $this->planPayload(['prp', 'haccp', 'incidents']))
            ->assertRedirect(route('admin.plans.index'));

        $plan = $this->haccp->fresh();
        $this->assertSame('120.00', $plan->price_monthly);
        $this->assertSame(2, $plan->included_branches);
        $this->assertNull($plan->max_sites);
        $this->assertSame(10, $plan->max_users);
        $this->assertTrue($plan->hasModule(PlanModule::Incidents));
        $this->assertFalse($plan->hasModule(PlanModule::Ccp));
    }

    public function test_module_added_to_haccp_is_part_of_iso_and_cannot_be_removed_there(): void
    {
        $this->iso->modules()->where('module_key', PlanModule::Incidents)->delete();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->put(route('admin.plans.update', $this->haccp), $this->planPayload([...array_map(fn (PlanModule $module): string => $module->value, PlanModule::haccp()), 'incidents']));
        $this->assertTrue($this->iso->fresh()->hasModule(PlanModule::Incidents));

        $this->put(route('admin.plans.update', $this->iso), $this->planPayload(['iso'], ['name' => ['ar' => 'ISO', 'en' => 'ISO 22000']]))
            ->assertRedirect(route('admin.plans.index'));

        $iso = $this->iso->fresh();
        $this->assertTrue($iso->hasModule(PlanModule::Prp));
        $this->assertTrue($iso->hasModule(PlanModule::Incidents));
        $this->assertTrue($iso->hasModule(PlanModule::Iso));
        $this->assertFalse($iso->hasModule(PlanModule::Monthly));
        $this->assertFalse($iso->modules()->where('module_key', PlanModule::Prp)->exists());
    }

    public function test_plan_validation(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->put(route('admin.plans.update', $this->haccp), $this->planPayload([], [
                'name' => ['ar' => 'خطة', 'en' => ''],
                'max_sites' => '1',
                'price_monthly' => '-5',
                'modules' => ['teleport'],
            ]))
            ->assertSessionHasErrors(['name.en', 'max_sites', 'price_monthly', 'modules.0']);

        $this->put(route('admin.plans.update', $this->haccp), $this->planPayload([], ['modules' => []]))
            ->assertSessionHasErrors('modules');

        $this->assertSame('100.00', $this->haccp->fresh()->price_monthly);
    }

    public function test_subscription_page_prices_the_active_branches_and_compares_plans(): void
    {
        $client = Client::factory()->active()->create();
        ClientBranch::factory()->for($client)->count(2)->create();
        $owner = ClientUser::factory()->for($client)->create();
        Subscription::factory()->for($client)->create(['plan_id' => $this->haccp->id]);

        // HACCP monthly: 100 + 1 extra branch × 50 = 150, +15% VAT = 172.50. ISO: 200 + 100 = 300 → 345.00.
        $this->actingAs($owner, 'client')
            ->get(route('portal.subscription'))
            ->assertOk()
            ->assertSee('172.50')
            ->assertSee('345.00')
            ->assertSee(route('portal.subscription'));
    }

    public function test_subscription_page_needs_subscription_permission(): void
    {
        $client = Client::factory()->active()->create();
        $branch = ClientBranch::factory()->for($client)->create();
        Subscription::factory()->for($client)->create(['plan_id' => $this->haccp->id]);
        $employee = ClientUser::factory()->forBranch($branch, ClientRole::createDefaultsFor($client)['branch_manager'])->create();

        $this->actingAs($employee, 'client')->get(route('portal.subscription'))->assertForbidden();
        $this->get(route('portal.home'))->assertOk()->assertDontSee(route('portal.subscription'));
    }
}
