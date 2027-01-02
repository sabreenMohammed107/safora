<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\DemoClientSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admins showing the password of portal users and agents (config safora.show_passwords, demo sites only).
 */
class ShowPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        config(['safora.show_passwords' => true]);
    }

    private function activeOwner(): ClientUser
    {
        $client = Client::factory()->active()->create();
        ClientBranch::factory()->for($client)->create();
        Subscription::factory()->for($client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        return ClientUser::factory()->for($client)->create();
    }

    private function showUrl(ClientUser $user): string
    {
        return route('admin.clients.users.password.show', [$user->client, $user]);
    }

    public function test_admin_sees_the_password_a_client_chose_and_the_view_is_audited(): void
    {
        $owner = $this->activeOwner();

        $this->actingAs($owner, 'client')->put(route('portal.account.password'), [
            'current_password' => 'password', 'password' => 'ChosenByMe1', 'password_confirmation' => 'ChosenByMe1',
        ])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('ChosenByMe1', (string) $owner->fresh()->getAttributes()['readable_password']);

        $this->actingAs(Admin::factory()->create(), 'admin')->postJson($this->showUrl($owner))
            ->assertOk()->assertExactJson(['password' => 'ChosenByMe1']);

        $entry = AuditLog::query()->where('event', 'password_viewed')->sole();
        $this->assertSame($owner->id, $entry->subject_id);
        $this->assertStringNotContainsString('ChosenByMe1', AuditLog::query()->get()->toJson());
        $this->assertArrayNotHasKey('readable_password', $owner->fresh()->toArray());
    }

    public function test_admin_sees_the_password_of_an_agent_and_of_a_team_member(): void
    {
        $agent = Agent::factory()->create();
        $member = Agent::factory()->create(['parent_id' => $agent->id]);
        $agent->assignOwnPassword('AgentSecret1')->save();
        $member->assignTemporaryPassword('MemberSecret1')->save();

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->postJson(route('admin.agents.password.show', $agent))->assertExactJson(['password' => 'AgentSecret1']);
        $this->postJson(route('admin.agents.password.show', $member))->assertExactJson(['password' => 'MemberSecret1']);
        $this->get(route('admin.agents.show', $agent))->assertOk()
            ->assertSee(__('common.show_password'))->assertDontSee('AgentSecret1');
    }

    public function test_an_existing_password_is_unknown_until_the_next_sign_in(): void
    {
        $owner = $this->activeOwner();
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->postJson($this->showUrl($owner))->assertExactJson(['password' => null]);
        $this->post(route('portal.login.store'), ['email' => $owner->email, 'password' => 'wrong-one']);
        $this->assertNull($owner->fresh()->readablePassword());

        $this->post(route('portal.login.store'), ['email' => $owner->email, 'password' => 'password']);
        $this->actingAs($admin, 'admin')->postJson($this->showUrl($owner))->assertExactJson(['password' => 'password']);
    }

    public function test_a_copy_that_no_longer_matches_is_never_shown(): void
    {
        $owner = $this->activeOwner();
        $owner->assignOwnPassword('FirstSecret1')->save();
        $owner->forceFill(['password' => 'SecondSecret1'])->save();

        $this->assertNull($owner->fresh()->readablePassword());
    }

    public function test_only_admins_who_manage_the_accounts_can_see_passwords(): void
    {
        $owner = $this->activeOwner();
        $agent = Agent::factory()->create();
        $viewer = Admin::factory()->create([
            'is_super_admin' => false,
            'admin_role_id' => AdminRole::factory()->create(['permissions' => [AdminPermission::ClientsView->value]])->id,
        ]);

        $this->postJson($this->showUrl($owner))->assertUnauthorized();
        $this->actingAs($viewer, 'admin');
        $this->postJson($this->showUrl($owner))->assertForbidden();
        $this->postJson(route('admin.agents.password.show', $agent))->assertForbidden();
    }

    public function test_a_user_of_another_company_or_a_support_account_is_not_found(): void
    {
        $owner = $this->activeOwner();
        $other = $this->activeOwner();
        $admin = Admin::factory()->create();
        $support = ClientUser::supportAccountFor($owner->client, $admin);

        $this->actingAs($admin, 'admin');
        $this->postJson(route('admin.clients.users.password.show', [$other->client, $owner]))->assertNotFound();
        $this->postJson(route('admin.clients.users.password.show', [$owner->client, $support]))->assertNotFound();
        $this->assertNull($support->fresh()->getAttributes()['readable_password']);
    }

    public function test_nothing_is_kept_or_shown_when_the_option_is_off(): void
    {
        $owner = $this->activeOwner();
        $owner->assignOwnPassword('KeptBefore1')->save();

        config(['safora.show_passwords' => false]);
        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->postJson($this->showUrl($owner))->assertNotFound();
        $this->get(route('admin.clients.show', $owner->client))->assertOk()->assertDontSee(__('common.show_password'));
        $this->artisan('safora:passwords:recover')->assertFailed();

        $owner->assignOwnPassword('ChangedAfter1')->save();
        $this->assertNull($owner->fresh()->getAttributes()['readable_password']);
    }

    public function test_recover_finds_demo_passwords_and_forget_erases_them(): void
    {
        $demo = $this->activeOwner();
        $demo->forceFill(['password' => DemoClientSeeder::PASSWORD])->save();
        $unknown = $this->activeOwner();
        $agent = Agent::factory()->create(['password' => DemoClientSeeder::PASSWORD]);

        $this->artisan('safora:passwords:recover')->expectsOutputToContain($unknown->email)->assertSuccessful();
        $this->assertSame(DemoClientSeeder::PASSWORD, $demo->fresh()->readablePassword());
        $this->assertSame(DemoClientSeeder::PASSWORD, $agent->fresh()->readablePassword());
        $this->assertNull($unknown->fresh()->readablePassword());

        $this->artisan('safora:passwords:recover', ['--forget' => true])->assertSuccessful();
        $this->assertNull($demo->fresh()->getAttributes()['readable_password']);
        $this->assertNull($agent->fresh()->getAttributes()['readable_password']);
    }
}
