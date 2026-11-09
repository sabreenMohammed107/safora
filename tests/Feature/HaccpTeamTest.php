<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\HaccpTeamRole;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\HaccpTeamMember;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A branch's HACCP team: members linked to the company's accounts, one leader per branch, backups from
 * the same branch, expired training, and branch / company isolation.
 */
class HaccpTeamTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create();
        $this->owner = ClientUser::factory()->for($this->client)->create(['name' => 'Huda Owner']);
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
    }

    private function asOwner(?ClientBranch $branch = null): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    public function test_a_member_linked_to_an_account_takes_its_name(): void
    {
        $this->asOwner()
            ->post(route('portal.haccp-team.store'), [
                'client_user_id' => $this->owner->id, 'name' => '', 'role' => 'leader',
                'qualification' => 'HACCP level 4', 'training_expires_on' => '2027-06-30',
            ])
            ->assertRedirect(route('portal.haccp-team.index'));

        $member = HaccpTeamMember::query()->sole();
        $this->assertSame(['Huda Owner', HaccpTeamRole::Leader, $this->branch->id, $this->client->id], [$member->name, $member->role, $member->branch_id, $member->client_id]);
        $this->assertSame('2027-06-30', $member->training_expires_on->toDateString());

        $this->get(route('portal.haccp-team.index'))->assertOk()->assertSee('Huda Owner')->assertDontSee(__('team.no_leader'));
    }

    public function test_a_member_without_an_account_needs_a_name(): void
    {
        $this->asOwner()->post(route('portal.haccp-team.store'), ['role' => 'quality'])->assertSessionHasErrors('name');

        $this->assertSame(0, HaccpTeamMember::count());
    }

    public function test_a_branch_has_only_one_leader(): void
    {
        $leader = HaccpTeamMember::factory()->forBranch($this->branch)->leader()->create(['name' => 'Sami']);

        $this->asOwner()
            ->post(route('portal.haccp-team.store'), ['name' => 'Second', 'role' => 'leader'])
            ->assertSessionHasErrors(['role' => __('team.validation.one_leader', ['name' => 'Sami'])]);

        $this->put(route('portal.haccp-team.update', $leader), ['name' => 'Sami', 'role' => 'leader'])->assertSessionHasNoErrors();

        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $this->asOwner($otherBranch)->post(route('portal.haccp-team.store'), ['name' => 'Other leader', 'role' => 'leader'])->assertSessionHasNoErrors();

        $this->assertSame(2, HaccpTeamMember::query()->where('role', HaccpTeamRole::Leader)->count());
    }

    public function test_an_account_appears_once_per_branch_and_must_be_the_companys(): void
    {
        HaccpTeamMember::factory()->forBranch($this->branch)->create(['client_user_id' => $this->owner->id]);
        $foreignUser = ClientUser::factory()->create();

        $this->asOwner();
        $this->post(route('portal.haccp-team.store'), ['client_user_id' => $this->owner->id, 'role' => 'quality'])->assertSessionHasErrors('client_user_id');
        $this->post(route('portal.haccp-team.store'), ['client_user_id' => $foreignUser->id, 'role' => 'quality'])->assertSessionHasErrors('client_user_id');

        $this->assertSame(1, HaccpTeamMember::count());
    }

    public function test_the_backup_must_be_another_member_of_the_same_branch(): void
    {
        $member = HaccpTeamMember::factory()->forBranch($this->branch)->create();
        $elsewhere = HaccpTeamMember::factory()->forBranch(ClientBranch::factory()->for($this->client)->create())->create();
        $colleague = HaccpTeamMember::factory()->forBranch($this->branch)->create();

        $this->asOwner();
        $this->put(route('portal.haccp-team.update', $member), ['name' => $member->name, 'role' => 'quality', 'backup_member_id' => $member->id])->assertSessionHasErrors('backup_member_id');
        $this->put(route('portal.haccp-team.update', $member), ['name' => $member->name, 'role' => 'quality', 'backup_member_id' => $elsewhere->id])->assertSessionHasErrors('backup_member_id');
        $this->put(route('portal.haccp-team.update', $member), ['name' => $member->name, 'role' => 'quality', 'backup_member_id' => $colleague->id])->assertSessionHasNoErrors();

        $this->assertTrue($member->fresh()->backup->is($colleague));
    }

    public function test_the_team_screen_flags_a_missing_leader_and_expired_training(): void
    {
        HaccpTeamMember::factory()->forBranch($this->branch)->create(['training_expires_on' => now()->subDay()->toDateString()]);

        $this->asOwner()->get(route('portal.haccp-team.index'))
            ->assertOk()
            ->assertSee(__('team.no_leader'))
            ->assertSee(trans_choice('team.expired_count', 1, ['count' => 1]));
    }

    public function test_members_of_another_branch_or_company_are_not_found(): void
    {
        $otherBranchMember = HaccpTeamMember::factory()->forBranch(ClientBranch::factory()->for($this->client)->create())->create(['name' => 'Branch B']);
        $foreignMember = HaccpTeamMember::factory()->create(['name' => 'Foreign']);

        $this->asOwner();

        foreach ([$otherBranchMember, $foreignMember] as $member) {
            $this->get(route('portal.haccp-team.edit', $member))->assertNotFound();
            $this->put(route('portal.haccp-team.update', $member), ['name' => 'Taken', 'role' => 'quality'])->assertNotFound();
            $this->delete(route('portal.haccp-team.destroy', $member))->assertNotFound();
        }

        $this->assertSame(['Branch B', 'Foreign'], [$otherBranchMember->fresh()->name, $foreignMember->fresh()->name]);
        $this->get(route('portal.haccp-team.index'))->assertDontSee('Branch B')->assertDontSee('Foreign');
    }

    public function test_a_member_is_removed(): void
    {
        $member = HaccpTeamMember::factory()->forBranch($this->branch)->create();

        $this->asOwner()->delete(route('portal.haccp-team.destroy', $member))->assertRedirect(route('portal.haccp-team.index'));

        $this->assertModelMissing($member);
    }

    public function test_a_user_without_the_haccp_plans_permission_is_forbidden(): void
    {
        $branchUser = ClientUser::factory()->forBranch($this->branch, ClientRole::createDefaultsFor($this->client)['branch_user'])->create();

        $this->actingAs($branchUser, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.haccp-team.index'))
            ->assertForbidden();
    }
}
