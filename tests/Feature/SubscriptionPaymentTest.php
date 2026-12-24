<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\BillingCycle;
use App\Enums\ClientUserRole;
use App\Enums\PaymentMethod;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\SectorCategory;
use App\Models\Setting;
use App\Models\Subscription;
use App\Notifications\SaforaNotice;
use App\Services\ClientApprovalService;
use App\Services\ClientRegistrationService;
use App\Services\SubscriptionPayments;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
    }

    private function approver(): Admin
    {
        $role = AdminRole::factory()->create(['permissions' => [
            AdminPermission::ClientsView->value,
            AdminPermission::ClientsApprove->value,
            AdminPermission::PlansManage->value,
        ]]);

        return Admin::factory()->withRole($role)->create();
    }

    /**
     * An approved client that has not paid yet.
     *
     * @return array{Client, ClientUser, Subscription}
     */
    private function approvedUnpaidClient(): array
    {
        $client = Client::factory()->active()->create();
        ClientBranch::factory()->for($client)->create();
        $owner = ClientUser::factory()->for($client)->create();
        $subscription = Subscription::factory()->for($client)->unpaid()->create([
            'plan_id' => Plan::where('code', Plan::HACCP)->value('id'),
        ]);

        return [$client, $owner, $subscription];
    }

    public function test_registration_saves_the_chosen_plan_and_cycle_and_the_admin_sees_it(): void
    {
        Storage::fake(ClientRegistrationService::DOCUMENT_DISK);
        $category = SectorCategory::factory()->create();

        $iso = Plan::where('code', Plan::ISO)->sole();

        $this->get(route('portal.register'))->assertOk()
            ->assertSee(Plan::where('code', Plan::HACCP)->sole()->name)
            ->assertSee($iso->name)
            ->assertSee(__('common.cycles.monthly'))
            ->assertSee(__('common.cycles.annual'));

        $this->post(route('portal.register.store'), [
            'company' => 'Waha Hotel',
            'sector_category_id' => $category->id,
            'contact_name' => 'Noura',
            'phone' => '+966 54 222 3344',
            'email' => 'quality@waha.example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'cr_number' => '1010998877',
            'plan_id' => $iso->id,
            'cycle' => 'annual',
            'documents' => [UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')],
        ])->assertRedirect(route('portal.login'));

        $client = Client::where('company', 'Waha Hotel')->sole();
        $this->assertSame(BillingCycle::Annual, $client->requested_cycle);
        $this->assertSame(Plan::ISO, $client->requestedPlan->code);

        $this->actingAs($this->approver(), 'admin')
            ->get(route('admin.clients.show', $client))
            ->assertOk()
            ->assertSee(__('admin.clients.client_choice', ['plan' => $client->requestedPlan->name, 'cycle' => __('common.cycles.annual')]));
    }

    public function test_registration_requires_a_plan_and_a_billing_cycle(): void
    {
        $this->post(route('portal.register.store'), ['company' => 'X'])->assertSessionHasErrors(['cycle', 'plan_id']);
        $this->post(route('portal.register.store'), ['company' => 'X', 'cycle' => 'weekly', 'plan_id' => 999])->assertSessionHasErrors(['cycle', 'plan_id']);
    }

    public function test_approval_leaves_the_subscription_unpaid_and_the_portal_shows_the_payment_screen(): void
    {
        $client = Client::factory()->create();
        ClientBranch::factory()->for($client)->create();
        $owner = ClientUser::factory()->for($client)->create();

        $subscription = app(ClientApprovalService::class)->approve(
            $client, Plan::where('code', Plan::HACCP)->sole(), BillingCycle::Monthly, actor: $this->approver(),
        );

        $this->assertFalse($subscription->refresh()->isPaid());

        Setting::write(SubscriptionPayments::BANK_SETTING, ['account_name' => 'SAFORA Co.', 'iban' => 'SA0380000000608010167519']);

        $this->actingAs($owner, 'client')->get(route('portal.home'))->assertRedirect(route('portal.payment'));
        $this->get(route('portal.blocked'))->assertRedirect(route('portal.payment'));
        $this->get(route('portal.payment'))->assertOk()
            ->assertSee(__('portal.payment.pay_now'))
            ->assertSee('SA0380000000608010167519')
            ->assertSee($subscription->transferReference());
    }

    public function test_a_free_subscription_is_paid_on_approval(): void
    {
        $client = Client::factory()->create();
        ClientBranch::factory()->for($client)->create();

        $subscription = app(ClientApprovalService::class)->approve(
            $client, Plan::where('code', Plan::HACCP)->sole(), BillingCycle::Monthly, discountPercent: 100,
        );

        $this->assertTrue($subscription->refresh()->isPaid());
    }

    public function test_the_owner_confirms_the_transfer_and_the_portal_opens_and_admins_are_told(): void
    {
        Notification::fake();
        $approver = $this->approver();
        $agent = Agent::factory()->create();
        [$client, $owner, $subscription] = $this->approvedUnpaidClient();
        $client->update(['agent_id' => $agent->id]);

        $this->actingAs($owner, 'client')
            ->post(route('portal.payment.confirm'), ['transfer_number' => 'TRX-5531'])
            ->assertRedirect(route('portal.home'));

        $subscription->refresh();
        $this->assertTrue($subscription->isPaid());
        $this->assertSame(PaymentMethod::BankTransfer, $subscription->payment_method);
        $this->assertSame('TRX-5531', $subscription->payment_reference);
        $this->assertNotNull($subscription->paid_amount);
        $this->assertDatabaseHas('activity_logs', ['client_id' => $client->id, 'event' => 'payment_confirmed']);

        $this->get(route('portal.home'))->assertOk();
        $this->get(route('portal.payment'))->assertRedirect(route('portal.home'));

        Notification::assertSentTo($approver, SaforaNotice::class, fn (SaforaNotice $notice): bool => $notice->key === 'client_paid');
        Notification::assertSentTo($agent, SaforaNotice::class, fn (SaforaNotice $notice): bool => $notice->key === 'agent_client_paid');

        // Confirming twice changes nothing.
        $this->assertFalse(app(SubscriptionPayments::class)->confirmByClient($subscription, $owner));
    }

    public function test_only_the_owner_can_confirm_the_payment(): void
    {
        [$client, , $subscription] = $this->approvedUnpaidClient();
        $member = ClientUser::factory()->for($client)->create(['role' => ClientUserRole::Member]);

        $this->actingAs($member, 'client')->get(route('portal.payment'))->assertOk()->assertSee(__('portal.payment.owner_only'));
        $this->post(route('portal.payment.confirm'))->assertForbidden();
        $this->assertFalse($subscription->refresh()->isPaid());
    }

    public function test_a_paid_or_pending_client_cannot_reach_the_payment_screen(): void
    {
        $client = Client::factory()->active()->create();
        ClientBranch::factory()->for($client)->create();
        $owner = ClientUser::factory()->for($client)->create();
        Subscription::factory()->for($client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        $this->actingAs($owner, 'client')->get(route('portal.payment'))->assertRedirect(route('portal.home'));
        $this->post(route('portal.payment.confirm'))->assertRedirect(route('portal.home'));

        $pending = ClientUser::factory()->for(Client::factory()->create())->create();
        $this->actingAs($pending, 'client')->get(route('portal.payment'))->assertRedirect(route('portal.blocked'));
    }

    public function test_an_admin_records_a_payment_and_the_owners_are_told(): void
    {
        Notification::fake();
        [$client, $owner, $subscription] = $this->approvedUnpaidClient();
        $admin = $this->approver();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.clients.show', $client))
            ->assertSee(__('admin.clients.payment.awaiting'))
            ->assertSee($subscription->transferReference());

        $this->post(route('admin.clients.payment', $client), ['payment_reference' => 'RCPT-77'])
            ->assertRedirect(route('admin.clients.show', $client));

        $subscription->refresh();
        $this->assertSame(PaymentMethod::Manual, $subscription->payment_method);
        $this->assertSame('RCPT-77', $subscription->payment_reference);
        $this->assertDatabaseHas('activity_logs', ['client_id' => $client->id, 'event' => 'payment_recorded']);
        Notification::assertSentTo($owner, SaforaNotice::class, fn (SaforaNotice $notice): bool => $notice->key === 'payment_recorded');

        $this->actingAs($owner, 'client')->get(route('portal.home'))->assertOk();
    }

    public function test_recording_a_payment_needs_the_approve_permission(): void
    {
        [$client] = $this->approvedUnpaidClient();
        $role = AdminRole::factory()->create(['permissions' => [AdminPermission::ClientsView->value]]);

        $this->actingAs(Admin::factory()->withRole($role)->create(), 'admin')
            ->post(route('admin.clients.payment', $client))
            ->assertForbidden();
    }

    public function test_the_admin_edits_the_bank_details(): void
    {
        $this->actingAs($this->approver(), 'admin')
            ->put(route('admin.payment-settings.update'), [
                'account_name' => 'SAFORA Co.',
                'bank_name' => 'Al Rajhi',
                'iban' => 'SA0380000000608010167519',
                'account_number' => '608010167519',
                'note' => 'Transfers are matched within a working day.',
            ])->assertRedirect();

        $this->assertSame('Al Rajhi', app(SubscriptionPayments::class)->bankDetails()['bank_name']);
        $this->get(route('admin.plans.index'))->assertOk()->assertSee('SA0380000000608010167519');
    }

    public function test_an_admin_visit_is_not_held_on_the_payment_screen(): void
    {
        [$client] = $this->approvedUnpaidClient();
        $role = AdminRole::factory()->create(['permissions' => [AdminPermission::ClientsView->value, AdminPermission::ClientsImpersonate->value]]);

        $this->actingAs(Admin::factory()->withRole($role)->create(), 'admin')
            ->post(route('admin.clients.impersonate', $client))
            ->assertRedirect(route('portal.home'));

        $this->get(route('portal.home'))->assertOk();
    }
}
