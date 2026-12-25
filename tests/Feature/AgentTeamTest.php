<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\ReferralController;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientUser;
use App\Notifications\SaforaNotice;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * «فريقي»: an agent's main account adds team members, who work on all the agency's clients.
 */
class AgentTeamTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_the_main_account_adds_a_member_who_works_on_the_agency_clients(): void
    {
        $agency = Agent::factory()->create();
        $client = Client::factory()->active()->create(['agent_id' => $agency->id]);
        $other = Client::factory()->active()->create(['agent_id' => Agent::factory()->create()->id]);

        $this->actingAs($agency, 'agent')->post(route('agent.team.store'), [
            'name' => 'سعيد', 'email' => 'Saeed@Example.com', 'phone' => '+966 500000000', 'locale' => 'ar',
        ])->assertRedirect(route('agent.team.index'))->assertSessionHas('credentials');

        $this->actingAs($agency, 'agent')->get(route('agent.team.index'))->assertOk()->assertSee('سعيد')->assertSee(__('agents.team.add'));

        $member = Agent::where('email', 'saeed@example.com')->firstOrFail();
        $this->assertSame($agency->id, $member->parent_id);
        $this->assertTrue($member->must_change_password);
        $this->assertSame($agency->id, $member->agencyId());

        $member->forceFill(['must_change_password' => false])->save();
        $this->flushSession();
        $this->actingAs($member, 'agent')->get(route('agent.clients.index'))->assertOk()->assertSee($client->company)->assertDontSee($other->company);
        $this->actingAs($member, 'agent')->get(route('agent.clients.show', $client))->assertOk();
        $this->actingAs($member, 'agent')->get(route('agent.clients.show', $other))->assertNotFound();
        $this->actingAs($member, 'agent')->get(route('agent.team.index'))->assertForbidden();
    }

    public function test_members_stop_with_their_main_account_and_only_main_accounts_are_listed_for_admins(): void
    {
        $agency = Agent::factory()->create(['name' => 'وكالة النور']);
        $member = Agent::factory()->memberOf($agency)->create(['name' => 'عضو الفريق']);

        $this->signIn();
        $this->get(route('admin.agents.index'))->assertOk()->assertSee('وكالة النور')->assertDontSee('عضو الفريق');
        $this->get(route('admin.agents.show', $agency))->assertOk()->assertSee('عضو الفريق');
        $this->get(route('admin.agents.show', $member))->assertRedirect(route('admin.agents.show', $agency));

        $agency->forceFill(['active' => false])->save();
        $this->actingAs($member->refresh(), 'agent')->get(route('agent.dashboard'))->assertRedirect(route('agent.login'));
    }

    public function test_a_member_cannot_touch_another_agency_member_and_referrals_count_for_the_agency(): void
    {
        $agency = Agent::factory()->create();
        $stranger = Agent::factory()->memberOf(Agent::factory()->create())->create();
        $member = Agent::factory()->memberOf($agency)->create();

        $this->actingAs($agency, 'agent')->patch(route('agent.team.status', $stranger), ['active' => 0])->assertNotFound();
        $this->actingAs($agency, 'agent')->patch(route('agent.team.status', $member), ['active' => 0])->assertRedirect();
        $this->assertFalse($member->refresh()->active);

        $member->forceFill(['active' => true])->save();
        $this->get(route('referral', $member->referral_code))->assertRedirect(route('portal.register'));
        $this->assertSame($member->id, session(ReferralController::SESSION_KEY));
        $this->assertSame($agency->id, $member->agencyId());
    }

    public function test_client_decisions_reach_the_whole_agent_team(): void
    {
        Notification::fake();
        $agency = Agent::factory()->create();
        $member = Agent::factory()->memberOf($agency)->create();
        $off = Agent::factory()->memberOf($agency)->inactive()->create();
        $client = Client::factory()->active()->create(['agent_id' => $agency->id]);

        app(Notifier::class)->clientDecided($client, 'approved');

        Notification::assertSentTo([$agency, $member], SaforaNotice::class);
        Notification::assertNotSentTo($off, SaforaNotice::class);
        $this->assertSame(0, ClientUser::count());
    }
}
