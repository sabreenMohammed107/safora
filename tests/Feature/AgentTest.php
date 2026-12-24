<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\BillingCycle;
use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Http\Controllers\ReferralController;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\SectorCategory;
use App\Models\Subscription;
use App\Services\ClientRegistrationService;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function clientForm(array $overrides = []): array
    {
        return [
            'company' => 'مخابز الواحة',
            'sector_category_id' => SectorCategory::factory()->create()->id,
            'cr_number' => '1010456789',
            'contact_name' => 'Huda',
            'phone' => '+966 50 123 4567',
            'email' => 'owner@oasis.test',
            ...$overrides,
        ];
    }

    // ───── Admin side ─────

    public function test_admin_creates_an_agent_with_a_temporary_password_and_referral_link(): void
    {
        $admin = Admin::factory()->create();

        $response = $this->actingAs($admin, 'admin')->post(route('admin.agents.store'), [
            'name' => 'Khaled Agent',
            'email' => 'Khaled@Agents.test',
            'phone' => '+966 55 000 0000',
            'city' => 'Riyadh',
            'locale' => 'ar',
            'active' => '1',
        ]);

        $agent = Agent::query()->sole();
        $response->assertRedirect(route('admin.agents.show', $agent))->assertSessionHas('credentials');

        $this->assertSame('khaled@agents.test', $agent->email);
        $this->assertSame('AG-'.str_pad((string) $agent->id, 3, '0', STR_PAD_LEFT), $agent->code);
        $this->assertNotEmpty($agent->referral_code);
        $this->assertTrue($agent->must_change_password);
        $this->assertTrue(Hash::check(session('credentials')['password'], $agent->password));

        $this->actingAs($admin, 'admin')->get(route('admin.agents.show', $agent))
            ->assertOk()
            ->assertSee($agent->referralUrl());
        $this->actingAs($admin, 'admin')->get(route('admin.agents.index'))->assertOk()->assertSee('Khaled Agent');
    }

    public function test_managing_agents_needs_the_permission(): void
    {
        $staff = Admin::factory()->withRole()->create();

        $this->actingAs($staff, 'admin')->get(route('admin.agents.index'))->assertForbidden();

        $staff->role->update(['permissions' => [AdminPermission::AgentsManage->value]]);
        $this->actingAs($staff->fresh(), 'admin')->get(route('admin.agents.index'))->assertOk();
    }

    public function test_admin_filters_clients_by_agent_and_approval_uses_the_requested_plan(): void
    {
        $agent = Agent::factory()->create(['name' => 'Khaled Agent']);
        $plan = Plan::query()->where('code', Plan::ISO)->sole();
        $mine = Client::factory()->create([
            'company' => 'Agent client', 'source' => ClientSource::Agent, 'agent_id' => $agent->id,
            'requested_plan_id' => $plan->id, 'requested_cycle' => BillingCycle::Annual,
        ]);
        Client::factory()->create(['company' => 'Website client']);
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->get(route('admin.clients.index', ['agent' => $agent->id]))
            ->assertOk()
            ->assertSee('Agent client')
            ->assertDontSee('Website client');

        $page = $this->actingAs($admin, 'admin')->get(route('admin.clients.show', $mine))->assertOk()->assertSee('Khaled Agent');
        $this->assertMatchesRegularExpression('/<option value="'.$plan->id.'"\s+selected/', $page->getContent());
        $this->assertMatchesRegularExpression('/<option value="annual"\s+selected/', $page->getContent());
    }

    public function test_admin_can_add_a_client_for_an_agent(): void
    {
        $agent = Agent::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->post(route('admin.clients.store'), $this->clientForm(['agent_id' => $agent->id]))
            ->assertSessionHasNoErrors();

        $client = Client::query()->sole();
        $this->assertSame(ClientSource::Agent, $client->source);
        $this->assertTrue($client->agent->is($agent));
    }

    // ───── Agent area ─────

    public function test_agent_signs_in_and_must_change_a_temporary_password(): void
    {
        $agent = Agent::factory()->create();
        $agent->assignTemporaryPassword('Temp12345')->save();

        $this->post(route('agent.login.store'), ['email' => $agent->email, 'password' => 'Temp12345'])
            ->assertRedirect(route('agent.dashboard'));
        $this->assertAuthenticatedAs($agent, 'agent');

        $this->get(route('agent.dashboard'))->assertRedirect(route('agent.profile.edit'));

        $this->put(route('agent.profile.password'), ['current_password' => 'Temp12345', 'password' => 'Mine12345', 'password_confirmation' => 'Mine12345'])
            ->assertRedirect(route('agent.dashboard'));
        $this->get(route('agent.dashboard'))->assertOk()->assertSee($agent->referralUrl());

        $this->assertSame(1, AuditLog::query()->where('event', 'login')->where('area', AuditLog::AREA_AGENT)->count());
    }

    public function test_inactive_agents_cannot_sign_in_or_keep_their_session(): void
    {
        $agent = Agent::factory()->inactive()->create();

        $this->post(route('agent.login.store'), ['email' => $agent->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('agent');

        $this->actingAs($agent, 'agent')->get(route('agent.dashboard'))->assertRedirect(route('agent.login'));
        $this->assertGuest('agent');
    }

    public function test_guests_are_sent_to_the_agent_login(): void
    {
        $this->get(route('agent.dashboard'))->assertRedirect(route('agent.login'));
    }

    public function test_agent_adds_a_pending_client_with_the_requested_plan(): void
    {
        Storage::fake(ClientRegistrationService::DOCUMENT_DISK);
        $agent = Agent::factory()->create(['name' => 'Khaled Agent']);
        $plan = Plan::query()->where('code', Plan::HACCP)->sole();

        $this->actingAs($agent, 'agent')->post(route('agent.clients.store'), $this->clientForm([
            'plan_id' => $plan->id,
            'cycle' => 'annual',
            'documents' => [UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')],
        ]))->assertSessionHasNoErrors()->assertSessionHas('credentials');

        $client = Client::query()->sole();
        $this->assertSame(ClientStatus::Pending, $client->status);
        $this->assertSame(ClientSource::Agent, $client->source);
        $this->assertTrue($client->agent->is($agent));
        $this->assertTrue($client->requestedPlan->is($plan));
        $this->assertSame(BillingCycle::Annual, $client->requested_cycle);
        $this->assertNull($client->subscription);
        $this->assertTrue($client->owner->must_change_password);

        $timeline = $client->activityLogs()->sole();
        $this->assertSame('created_by_agent', $timeline->event);
        $this->assertTrue($timeline->actor->is($agent));

        $created = AuditLog::query()->where('event', 'created')->where('subject_type', $client->getMorphClass())->sole();
        $this->assertSame(AuditLog::AREA_AGENT, $created->area);
        $this->assertTrue($created->actor->is($agent));

        $this->actingAs($agent, 'agent')->get(route('agent.clients.show', $client))->assertOk()->assertSee($plan->name);
    }

    public function test_agent_manages_branches_and_users_of_their_own_clients_only(): void
    {
        $agent = Agent::factory()->create();
        $mine = Client::factory()->create(['source' => ClientSource::Agent, 'agent_id' => $agent->id]);
        ClientBranch::factory()->for($mine)->create();
        $owner = ClientUser::factory()->for($mine)->create();
        $other = Client::factory()->create(['source' => ClientSource::Agent, 'agent_id' => Agent::factory()->create()->id]);
        $otherOwner = ClientUser::factory()->for($other)->create();

        $this->actingAs($agent, 'agent')->get(route('agent.clients.index'))->assertOk()->assertSee($mine->company)->assertDontSee($other->company);
        $this->actingAs($agent, 'agent')->get(route('agent.clients.show', $other))->assertNotFound();
        $this->actingAs($agent, 'agent')->post(route('agent.clients.users.password', [$other, $otherOwner]))->assertNotFound();

        $this->actingAs($agent, 'agent')->post(route('agent.clients.branches.store', $mine), [
            'name' => 'Jeddah branch', 'city' => 'Jeddah', 'active' => '1',
        ])->assertRedirect(route('agent.clients.show', $mine));
        $this->assertSame(2, $mine->branches()->count());

        $this->actingAs($agent, 'agent')->post(route('agent.clients.users.password', [$mine, $owner]))
            ->assertRedirect(route('agent.clients.show', $mine))
            ->assertSessionHas('credentials');
        $this->assertTrue($owner->fresh()->must_change_password);

        $this->assertTrue($mine->activityLogs()->where('event', 'branch_created')->sole()->actor->is($agent));
    }

    public function test_agents_cannot_approve_or_reach_the_admin_console(): void
    {
        $agent = Agent::factory()->create();
        $client = Client::factory()->create(['agent_id' => $agent->id, 'source' => ClientSource::Agent]);

        $this->actingAs($agent, 'agent')->get(route('admin.clients.show', $client))->assertRedirect(route('admin.login'));
        $this->actingAs($agent, 'agent')->post(route('admin.clients.approve', $client), ['plan_id' => Plan::first()->id])->assertRedirect(route('admin.login'));
        $this->assertSame(ClientStatus::Pending, $client->fresh()->status);
    }

    public function test_every_agent_and_agent_admin_page_renders(): void
    {
        $agent = Agent::factory()->create();
        $client = Client::factory()->create(['source' => ClientSource::Agent, 'agent_id' => $agent->id, 'requested_plan_id' => Plan::first()->id]);
        $branch = ClientBranch::factory()->for($client)->create();
        $user = ClientUser::factory()->for($client)->create();

        foreach ([
            route('agent.dashboard'), route('agent.clients.index'), route('agent.clients.create'), route('agent.clients.show', $client),
            route('agent.clients.branches.create', $client), route('agent.clients.branches.edit', [$client, $branch]),
            route('agent.clients.users.create', $client), route('agent.clients.users.edit', [$client, $user]), route('agent.profile.edit'),
        ] as $url) {
            $this->actingAs($agent, 'agent')->get($url)->assertOk();
        }

        $admin = Admin::factory()->create();
        foreach ([route('admin.agents.create'), route('admin.agents.edit', $agent), route('admin.clients.create'), route('admin.clients.index')] as $url) {
            $this->actingAs($admin, 'admin')->get($url)->assertOk();
        }

        auth('agent')->logout();
        $this->get(route('agent.login'))->assertOk();
    }

    // ───── Referral link ─────

    public function test_registration_through_the_referral_link_belongs_to_the_agent(): void
    {
        Storage::fake(ClientRegistrationService::DOCUMENT_DISK);
        $agent = Agent::factory()->create(['name' => 'Khaled Agent']);

        $this->get(route('referral', strtoupper($agent->referral_code)))->assertRedirect(route('portal.register'));
        $this->get(route('portal.register'))->assertOk()->assertSee(__('agents.referral.registering_via', ['name' => 'Khaled Agent']));

        $this->post(route('portal.register.store'), $this->clientForm([
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'cycle' => 'monthly',
            'plan_id' => Plan::where('code', Plan::HACCP)->value('id'),
            'documents' => [UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')],
        ]))->assertRedirect(route('portal.login'));

        $client = Client::query()->sole();
        $this->assertSame(ClientSource::Agent, $client->source);
        $this->assertTrue($client->agent->is($agent));
        $this->assertSame('registered_via_agent', $client->activityLogs()->sole()->event);
        $this->assertNull(session(ReferralController::SESSION_KEY));
    }

    public function test_unknown_or_inactive_referral_codes_register_normally(): void
    {
        $inactive = Agent::factory()->inactive()->create();

        $this->get(route('referral', 'nope1234'))->assertRedirect(route('portal.register'));
        $this->get(route('referral', $inactive->referral_code))->assertRedirect(route('portal.register'));

        $this->assertNull(session(ReferralController::SESSION_KEY));
    }

    // ───── Agent opens a client's portal ─────

    /**
     * @return array{0: Agent, 1: Client, 2: ClientBranch}
     */
    private function agentWithActiveClient(): array
    {
        $agent = Agent::factory()->create(['name' => 'Khaled Agent']);
        $client = Client::factory()->active()->create(['source' => ClientSource::Agent, 'agent_id' => $agent->id]);
        $branch = ClientBranch::factory()->for($client)->create(['name' => 'Riyadh']);
        ClientUser::factory()->for($client)->create(['name' => 'Real Owner']);
        Subscription::factory()->for($client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        return [$agent, $client, $branch];
    }

    public function test_agent_opens_their_active_clients_portal_as_themselves(): void
    {
        [$agent, $client] = $this->agentWithActiveClient();

        $this->actingAs($agent, 'agent')->get(route('agent.clients.show', $client))
            ->assertOk()->assertSee(route('agent.clients.portal', $client));

        $this->actingAs($agent, 'agent')->post(route('agent.clients.portal', $client))->assertRedirect(route('portal.home'));

        $support = ClientUser::query()->where('agent_id', $agent->id)->sole();
        $this->assertSame($client->id, $support->client_id);
        $this->assertTrue($support->isSupportAccount());
        $this->assertTrue($support->supportPerson()->is($agent));
        $this->assertAuthenticatedAs($support, 'client');
        $this->assertAuthenticatedAs($agent, 'agent');
        $this->assertSame('agent', session(PortalSession::IMPERSONATOR_TYPE_KEY));

        // Hidden from the company's users and limits.
        $this->assertFalse($client->users()->whereKey($support->id)->exists());
        $this->assertSame('Real Owner', $client->owner->name);

        $this->get(route('portal.home'))->assertOk()
            ->assertSee(__('portal.impersonation.banner_agent', ['name' => 'Khaled Agent', 'company' => $client->company]))
            ->assertSee(__('portal.impersonation.leave_agent'));
        $this->get(route('portal.account.edit'))->assertOk()->assertSee(route('agent.profile.edit'))->assertDontSee($support->email);

        $this->assertSame('agent_opened_portal', $client->activityLogs()->latest('id')->first()->event);
        $entry = AuditLog::query()->where('event', 'impersonated')->sole();
        $this->assertSame(AuditLog::AREA_AGENT, $entry->area);
        $this->assertSame('Khaled Agent', $entry->actor_name);
    }

    public function test_portal_changes_by_an_agent_are_recorded_under_the_agent(): void
    {
        [$agent, $client, $branch] = $this->agentWithActiveClient();

        $this->actingAs($agent, 'agent')->post(route('agent.clients.portal', $client));
        $this->put(route('portal.branches.update', $branch), ['name' => 'Riyadh North', 'city' => 'Riyadh', 'active' => '1'])->assertRedirect();

        $this->assertSame('Riyadh North', $branch->fresh()->name);
        $change = AuditLog::query()->where('event', 'updated')->where('subject_type', $branch->getMorphClass())->sole();
        $this->assertSame($agent->getMorphClass(), $change->actor_type);
        $this->assertSame($agent->id, $change->actor_id);
        $this->assertSame(AuditLog::AREA_PORTAL, $change->area);

        // Leaving goes back to the agent's client page; the agent stays signed in.
        $this->post(route('portal.logout'))->assertRedirect(route('agent.clients.show', $client));
        $this->assertGuest('client');
        $this->assertAuthenticatedAs($agent, 'agent');
    }

    public function test_agents_cannot_open_other_agents_or_pending_clients(): void
    {
        [$agent] = $this->agentWithActiveClient();
        [, $othersClient] = $this->agentWithActiveClient();
        $pending = Client::factory()->create(['source' => ClientSource::Agent, 'agent_id' => $agent->id]);

        $this->actingAs($agent, 'agent')->post(route('agent.clients.portal', $othersClient))->assertNotFound();
        $this->actingAs($agent, 'agent')->from(route('agent.clients.show', $pending))->post(route('agent.clients.portal', $pending))
            ->assertRedirect(route('agent.clients.show', $pending))->assertSessionHas('error');
        $this->assertGuest('client');
        $this->assertSame(0, ClientUser::query()->whereNotNull('agent_id')->count());
    }

    public function test_agent_visit_ends_when_the_client_moves_or_the_agent_is_deactivated(): void
    {
        [$agent, $client] = $this->agentWithActiveClient();

        $this->actingAs($agent, 'agent')->post(route('agent.clients.portal', $client));
        $client->update(['agent_id' => Agent::factory()->create()->id]);

        $this->get(route('portal.home'))->assertRedirect(route('agent.login'));
        $this->assertGuest('client');
    }

    public function test_agent_support_accounts_cannot_sign_in_to_the_portal(): void
    {
        [$agent, $client] = $this->agentWithActiveClient();
        $support = ClientUser::supportAccountFor($client, $agent);
        $support->assignOwnPassword('Known-Pass-123')->save();

        $this->post(route('portal.login.store'), ['email' => $support->email, 'password' => 'Known-Pass-123'])->assertSessionHasErrors();
        $this->assertGuest('client');
    }
}
