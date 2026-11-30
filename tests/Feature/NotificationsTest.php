<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\BillingCycle;
use App\Enums\SectorSource;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRequest;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Sector;
use App\Models\Subscription;
use App\Services\ClientApprovalService;
use App\Services\PortalSession;
use App\Services\ProductRequestService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

/**
 * The bell in the top bar: who is notified about product requests and client decisions, opening and
 * marking notifications read, and the top bar itself in the admin console, agent area and portal.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    private Sector $dairy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create(['company' => 'مطاعم الريف']);
        $this->branch = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->dairy = Sector::factory()->create(['key' => 'Dairy', 'name' => ['ar' => 'ألبان']]);
        $this->client->extraSectors()->attach($this->dairy, ['source' => SectorSource::Granted]);
    }

    public function test_approvers_hear_about_product_requests_and_the_requester_about_the_decision(): void
    {
        $approver = Admin::factory()->create();
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();
        $developer = Admin::factory()->create(['is_developer' => true]);
        $member = ClientUser::factory()->forBranch($this->branch, ClientRole::createDefaultsFor($this->client)['branch_manager'])->create();
        $support = ClientUser::supportAccountFor($this->client, $approver);

        $requests = app(ProductRequestService::class);
        $request = $requests->submit($member, $this->branch, ['name' => 'لبنة بالزعتر', 'sector_id' => $this->dairy->id, 'description' => 'x', 'reason' => 'y']);

        $this->assertSame(1, $approver->notifications()->count());
        $this->assertSame('product_requested', $approver->notifications()->first()->data['key']);
        $this->assertSame(0, $viewer->notifications()->count(), 'Only staff who can approve hear about requests.');
        $this->assertSame(0, $developer->notifications()->count(), 'Developer accounts stay out of notifications.');

        $requests->reject($request, $approver, 'غير مطابق');

        $this->assertSame('product_request_rejected', $member->notifications()->first()?->data['key']);
        $this->assertSame('غير مطابق', $member->notifications()->first()->data['params']['note']);
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->assertSame(0, $support->notifications()->count(), 'Hidden support accounts are never notified.');
    }

    public function test_an_agent_and_the_owners_hear_when_the_client_is_approved(): void
    {
        $agent = Agent::factory()->create();
        $pending = Client::factory()->create(['agent_id' => $agent->id, 'company' => 'مخابز الشمال']);
        $owner = ClientUser::factory()->for($pending)->create();

        app(ClientApprovalService::class)->approve($pending, Plan::where('code', Plan::HACCP)->firstOrFail(), BillingCycle::Annual);

        $this->assertSame('agent_client_approved', $agent->notifications()->sole()->data['key']);
        $this->assertSame(route('agent.clients.show', $pending, absolute: false), $agent->notifications()->sole()->data['url']);
        $this->assertSame('client_approved', $owner->notifications()->sole()->data['key']);

        app(ClientApprovalService::class)->suspend($pending->refresh(), 'سداد متأخر');
        $this->assertEqualsCanonicalizing(['agent_client_approved', 'agent_client_suspended'], $agent->notifications()->get()->pluck('data.key')->all());
        $this->assertSame(1, $owner->notifications()->count(), 'Owners hear only about the approval.');
    }

    public function test_the_bell_lists_notifications_opens_them_and_marks_all_read(): void
    {
        $approver = Admin::factory()->create();
        $other = Admin::factory()->create();
        app(ProductRequestService::class)->submit($this->owner, $this->branch, ['name' => 'لبنة', 'sector_id' => $this->dairy->id, 'description' => 'x', 'reason' => 'y']);
        app(ProductRequestService::class)->submit($this->owner, $this->branch, ['name' => 'قشطة', 'sector_id' => $this->dairy->id, 'description' => 'x', 'reason' => 'y']);
        $first = $approver->notifications()->oldest()->first();

        $this->actingAs($approver, 'admin')->get(route('admin.dashboard'))->assertOk()
            ->assertSee(__('notifications.title'))
            ->assertSee(__('notifications.messages.product_requested', ['name' => 'لبنة', 'company' => 'مطاعم الريف']))
            ->assertSee(route('admin.notifications.open', $first->id))
            ->assertSee(route('admin.profile.edit'));

        // Opening one marks it read and follows its link; someone else's is not found.
        $this->get(route('admin.notifications.open', $first->id))->assertRedirect(route('admin.requests.index', absolute: false));
        $this->assertNotNull($first->refresh()->read_at);
        $this->actingAs($other, 'admin')->get(route('admin.notifications.open', $first->id))->assertNotFound();

        $this->actingAs($approver, 'admin')->get(route('admin.notifications.index'))->assertOk()->assertSee('قشطة');
        $this->post(route('admin.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $approver->unreadNotifications()->count());
        $this->assertSame(2, $other->unreadNotifications()->count());
    }

    public function test_every_area_has_the_top_bar_with_profile_bell_language_and_sign_out(): void
    {
        $agent = Agent::factory()->create();

        $this->actingAs($agent, 'agent')->get(route('agent.dashboard'))->assertOk()
            ->assertSee(route('agent.profile.edit'))->assertSee(route('agent.notifications.index'))->assertSee(route('agent.logout'))
            ->assertSee(route('locale.update', 'en'));
        $this->get(route('agent.notifications.index'))->assertOk()->assertSee(__('notifications.empty'));

        $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.home'))->assertOk()
            ->assertSee(route('portal.account.edit').'#me')->assertSee(route('portal.notifications.index'))->assertSee(route('portal.logout'))
            ->assertSee($this->owner->email)
            ->assertSee(__('portal.nav.plan_hazards'));
        $this->get(route('portal.notifications.index'))->assertOk();

        // An admin inside the portal: the support account's internal email never shows.
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->post(route('admin.clients.impersonate', $this->client))->assertRedirect(route('portal.home'));
        $support = ClientUser::supportAccountFor($this->client, $admin);
        $this->get(route('portal.home'))->assertOk()
            ->assertSee(__('portal.impersonation.support'))
            ->assertDontSee($support->email);
    }

    public function test_notification_rows_stay_out_of_the_audit_trail(): void
    {
        Admin::factory()->create();
        $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->post(route('portal.product-requests.store'), ['name' => 'جبنة قريش', 'sector_id' => $this->dairy->id, 'description' => 'x', 'reason' => 'y'])
            ->assertRedirect();

        $this->assertSame(1, DatabaseNotification::query()->count());
        $this->assertDatabaseMissing('audit_logs', ['subject_type' => DatabaseNotification::class]);
        $this->assertSame(1, ClientRequest::query()->count());
    }
}
