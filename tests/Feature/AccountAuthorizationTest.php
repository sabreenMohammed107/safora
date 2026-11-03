<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\ClientPermission;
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
 * One-click (de)activation, portal password resets and the rule that users.manage never lets
 * a non-owner hand out, or take over an account with, more access than they hold themselves.
 */
class AccountAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    /** @var array<string, ClientRole> */
    private array $defaults;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create();
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->defaults = ClientRole::createDefaultsFor($this->client);
    }

    private function member(ClientRole $role): ClientUser
    {
        return ClientUser::factory()->forBranch($this->branch, $role)->create();
    }

    /**
     * An employee who may manage accounts but holds no other permission.
     */
    private function userManager(): ClientUser
    {
        return $this->member(ClientRole::factory()->for($this->client)->granting([ClientPermission::UsersManage])->create());
    }

    /**
     * @return array<string, mixed>
     */
    private function memberPayload(array $overrides = []): array
    {
        return [
            'name' => 'Laila', 'email' => 'laila@example.com',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'role' => 'member', 'branch_id' => $this->branch->id,
            'client_role_id' => $this->defaults['branch_user']->id, 'active' => '1',
            ...$overrides,
        ];
    }

    public function test_user_manager_cannot_assign_a_role_with_permissions_they_lack(): void
    {
        $manager = $this->userManager();
        $limitedRole = ClientRole::factory()->for($this->client)->granting([ClientPermission::UsersManage])->create();

        $this->actingAs($manager, 'client')
            ->post(route('portal.team.members.store'), $this->memberPayload(['client_role_id' => $this->defaults['branch_manager']->id]))
            ->assertSessionHasErrors(['client_role_id' => __('portal.team.errors.role_beyond_own')]);

        $this->post(route('portal.team.members.store'), $this->memberPayload(['client_role_id' => $limitedRole->id]))
            ->assertRedirect(route('portal.team.index'));

        $this->assertSame($limitedRole->id, ClientUser::where('email', 'laila@example.com')->value('client_role_id'));
    }

    public function test_user_manager_cannot_take_over_a_more_powerful_account(): void
    {
        $manager = $this->userManager();
        $branchManager = $this->member($this->defaults['branch_manager']);

        $this->actingAs($manager, 'client');
        $this->get(route('portal.team.members.edit', $branchManager))->assertForbidden();
        $this->post(route('portal.team.members.password', $branchManager))->assertForbidden();
        $this->patch(route('portal.team.members.status', $branchManager), ['active' => '0'])->assertForbidden();

        $this->assertTrue($branchManager->fresh()->active);
        $this->assertFalse($branchManager->fresh()->must_change_password);
    }

    public function test_non_owner_cannot_change_their_own_role_or_branch(): void
    {
        $manager = $this->userManager();
        $otherBranch = ClientBranch::factory()->for($this->client)->create();

        $this->actingAs($manager, 'client')
            ->put(route('portal.team.members.update', $manager), $this->memberPayload([
                'name' => $manager->name, 'email' => $manager->email, 'password' => '', 'password_confirmation' => '',
                'client_role_id' => $manager->client_role_id, 'branch_id' => $otherBranch->id,
            ]))
            ->assertSessionHasErrors(['client_role_id' => __('portal.team.errors.self_access')]);

        $this->assertSame($this->branch->id, $manager->fresh()->branch_id);
    }

    public function test_nobody_resets_or_deactivates_their_own_account_from_the_team_list(): void
    {
        $this->actingAs($this->owner, 'client');

        $this->post(route('portal.team.members.password', $this->owner))->assertForbidden();
        $this->patch(route('portal.team.members.status', $this->owner), ['active' => '0'])->assertForbidden();
    }

    public function test_owner_deactivates_reactivates_and_resets_a_member(): void
    {
        $employee = $this->member($this->defaults['branch_user']);

        $this->actingAs($this->owner, 'client')
            ->patch(route('portal.team.members.status', $employee), ['active' => '0'])
            ->assertSessionHas('status', __('accounts.flash.user_deactivated', ['name' => $employee->name]));
        $this->assertFalse($employee->fresh()->active);
        $this->assertDatabaseHas('activity_logs', ['client_id' => $this->client->id, 'event' => 'team_member_deactivated']);

        $this->patch(route('portal.team.members.status', $employee), ['active' => '1']);
        $this->assertTrue($employee->fresh()->active);

        $this->post(route('portal.team.members.password', $employee))
            ->assertSessionHas('credentials', fn (array $credentials): bool => $credentials['email'] === $employee->email);
        $this->assertTrue($employee->fresh()->must_change_password);
    }

    public function test_portal_branch_toggle_keeps_the_last_active_branch(): void
    {
        $second = ClientBranch::factory()->for($this->client)->create();

        $this->actingAs($this->owner, 'client')
            ->patch(route('portal.branches.status', $second), ['active' => '0'])
            ->assertSessionHas('status');
        $this->assertFalse($second->fresh()->active);

        $this->patch(route('portal.branches.status', $this->branch), ['active' => '0'])
            ->assertSessionHas('error', __('accounts.errors.last_branch'));
        $this->assertTrue($this->branch->fresh()->active);
    }

    public function test_status_routes_are_tenant_scoped(): void
    {
        $outsider = ClientUser::factory()->for(Client::factory()->active())->create();
        Subscription::factory()->for($outsider->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        ClientBranch::factory()->for($outsider->client)->create();
        $employee = $this->member($this->defaults['branch_user']);

        $this->actingAs($outsider, 'client');
        $this->patch(route('portal.team.members.status', $employee), ['active' => '0'])->assertNotFound();
        $this->patch(route('portal.branches.status', $this->branch), ['active' => '0'])->assertNotFound();
        $this->assertTrue($employee->fresh()->active);
    }

    public function test_admin_toggles_protect_last_branch_and_last_owner(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.clients.branches.status', [$this->client, $this->branch]), ['active' => '0'])
            ->assertSessionHas('error', __('accounts.errors.last_branch'));

        $this->patch(route('admin.clients.users.status', [$this->client, $this->owner]), ['active' => '0'])
            ->assertSessionHas('error', __('accounts.errors.last_owner'));

        $this->assertTrue($this->branch->fresh()->active);
        $this->assertTrue($this->owner->fresh()->active);

        $employee = $this->member($this->defaults['branch_user']);
        $this->patch(route('admin.clients.users.status', [$this->client, $employee]), ['active' => '0'])->assertSessionHas('status');
        $this->assertFalse($employee->fresh()->active);
    }

    public function test_admin_toggles_require_account_permission_and_matching_client(): void
    {
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();
        $otherClient = Client::factory()->active()->create();

        $this->actingAs($viewer, 'admin')
            ->patch(route('admin.clients.users.status', [$this->client, $this->owner]), ['active' => '0'])
            ->assertForbidden();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->patch(route('admin.clients.branches.status', [$otherClient, $this->branch]), ['active' => '0'])
            ->assertNotFound();
    }
}
