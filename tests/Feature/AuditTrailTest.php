<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientDocument;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\SectorCategory;
use App\Models\Subscription;
use App\Services\ClientRegistrationService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function clientForm(SectorCategory $category, array $overrides = []): array
    {
        return [
            'company' => 'مخابز الواحة',
            'sector_category_id' => $category->id,
            'cr_number' => '1010456789',
            'contact_name' => 'Huda',
            'phone' => '+966 50 123 4567',
            'email' => 'owner@oasis.test',
            ...$overrides,
        ];
    }

    private function developer(): Admin
    {
        $this->artisan('safora:developer', ['email' => 'dev@safora.test', '--password' => 'DevPass123', '--no-interaction' => true])
            ->assertSuccessful();

        return Admin::query()->where('email', 'dev@safora.test')->sole();
    }

    // ───── Admin creates a client ─────

    public function test_admin_creates_a_pending_client_from_the_admin_source(): void
    {
        Storage::fake(ClientRegistrationService::DOCUMENT_DISK);
        $admin = Admin::factory()->create(['name' => 'Mona']);
        $category = SectorCategory::factory()->create();

        $response = $this->actingAs($admin, 'admin')->post(route('admin.clients.store'), $this->clientForm($category, [
            'documents' => [UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')],
        ]));

        $client = Client::query()->sole();
        $response->assertRedirect(route('admin.clients.show', $client))
            ->assertSessionHas('credentials', fn (array $credentials): bool => $credentials['email'] === 'owner@oasis.test');

        $this->assertSame(ClientStatus::Pending, $client->status);
        $this->assertSame(ClientSource::Admin, $client->source);
        $this->assertSame(1, $client->branches()->count());
        $this->assertSame(1, $client->documents()->count());

        $owner = $client->owner;
        $this->assertTrue($owner->must_change_password);
        $this->assertTrue(Hash::check(session('credentials')['password'], $owner->password));

        $timeline = $client->activityLogs()->sole();
        $this->assertSame('created_by_admin', $timeline->event);
        $this->assertTrue($timeline->actor->is($admin));

        $entry = AuditLog::query()->where('event', 'created')->where('subject_type', $client->getMorphClass())->sole();
        $this->assertSame(AuditLog::AREA_ADMIN, $entry->area);
        $this->assertSame('Mona', $entry->actor_name);
        $this->assertSame($client->id, $entry->client_id);
        $this->assertSame('admin', $entry->details['new']['source']);
    }

    public function test_admin_may_type_the_password_and_documents_are_optional(): void
    {
        $category = SectorCategory::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->post(route('admin.clients.store'), $this->clientForm($category, ['password' => 'Chosen123', 'password_confirmation' => 'Chosen123']))
            ->assertSessionHasNoErrors();

        $owner = ClientUser::query()->sole();
        $this->assertTrue(Hash::check('Chosen123', $owner->password));
        $this->assertTrue($owner->must_change_password);
    }

    public function test_creating_clients_needs_the_permission(): void
    {
        $staff = Admin::factory()->withRole()->create();
        $category = SectorCategory::factory()->create();

        $this->actingAs($staff, 'admin')->get(route('admin.clients.create'))->assertForbidden();
        $this->actingAs($staff, 'admin')->post(route('admin.clients.store'), $this->clientForm($category))->assertForbidden();
        $this->assertSame(0, Client::query()->count());

        $staff->role->update(['permissions' => [AdminPermission::ClientsView->value, AdminPermission::ClientsCreate->value]]);
        $this->actingAs($staff->fresh(), 'admin')->get(route('admin.clients.create'))->assertOk()->assertSee(__('admin.clients.create.heading'));
    }

    public function test_website_registration_is_marked_as_website_and_audited(): void
    {
        $this->seed(PlanSeeder::class);

        Storage::fake(ClientRegistrationService::DOCUMENT_DISK);
        $category = SectorCategory::factory()->create();

        $this->post(route('portal.register.store'), $this->clientForm($category, [
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'cycle' => 'monthly',
            'plan_id' => Plan::where('code', Plan::HACCP)->value('id'),
            'documents' => [UploadedFile::fake()->create('cr.pdf', 100, 'application/pdf')],
        ]))->assertRedirect(route('portal.login'));

        $client = Client::query()->sole();
        $this->assertSame(ClientSource::Website, $client->source);
        $this->assertFalse($client->owner->must_change_password);

        $entry = AuditLog::query()->where('event', 'registered')->sole();
        $this->assertSame(AuditLog::AREA_PUBLIC, $entry->area);
        $this->assertSame('Huda', $entry->actor_name);
        $this->assertSame($client->id, $entry->client_id);
    }

    public function test_client_page_shows_document_sizes_without_the_intl_extension(): void
    {
        $client = Client::factory()->create();
        $client->documents()->create([
            'type' => ClientDocument::TYPE_REGISTRATION,
            'original_name' => 'cr.pdf',
            'file_path' => 'clients/1/documents/cr.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1468006,
        ]);

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.clients.show', $client))
            ->assertOk()
            ->assertSee('1.4 MB')
            ->assertSee(__('clients.sources.website'));

        $this->assertSame('512 B', (new ClientDocument(['size' => 512]))->readableSize());
        $this->assertSame('2 KB', (new ClientDocument(['size' => 2048]))->readableSize());
    }

    public function test_clients_can_be_filtered_by_source(): void
    {
        Client::factory()->create(['company' => 'From website']);
        Client::factory()->create(['company' => 'From admin', 'source' => ClientSource::Admin]);

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.clients.index', ['source' => 'admin']))
            ->assertOk()
            ->assertSee('From admin')
            ->assertDontSee('From website');
    }

    // ───── Audit trail ─────

    public function test_sign_in_sign_out_and_failed_sign_in_are_recorded(): void
    {
        $admin = Admin::factory()->create();

        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'wrong-password']);
        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('admin.logout'));

        $this->assertSame(['login_failed', 'login', 'logout'], AuditLog::query()->orderBy('id')->pluck('event')->all());

        $failed = AuditLog::query()->where('event', 'login_failed')->sole();
        $this->assertSame($admin->email, $failed->details['email']);
        $this->assertStringNotContainsString('wrong-password', (string) json_encode($failed->getAttributes()));

        $login = AuditLog::query()->where('event', 'login')->sole();
        $this->assertTrue($login->actor->is($admin));
        $this->assertSame(AuditLog::AREA_ADMIN, $login->area);
    }

    public function test_updates_record_old_and_new_values_and_hide_passwords(): void
    {
        $admin = Admin::factory()->create();
        $staff = Admin::factory()->withRole()->create(['name' => 'Old name']);

        $this->actingAs($admin, 'admin')->put(route('admin.staff.update', $staff), [
            'name' => 'New name',
            'email' => $staff->email,
            'locale' => 'ar',
            'admin_role_id' => $staff->admin_role_id,
            'active' => '1',
            'password' => 'Another123',
            'password_confirmation' => 'Another123',
        ])->assertSessionHasNoErrors();

        $entry = AuditLog::query()->where('event', 'updated')->where('subject_id', $staff->id)->sole();
        $this->assertSame('Old name', $entry->details['old']['name']);
        $this->assertSame('New name', $entry->details['new']['name']);
        $this->assertSame('••••••', $entry->details['new']['password']);
        $this->assertStringNotContainsString('Another123', (string) json_encode($entry->details));
        $this->assertStringNotContainsString($staff->fresh()->password, (string) json_encode($entry->details));
    }

    public function test_deletes_are_recorded_with_the_old_values(): void
    {
        $admin = Admin::factory()->create();
        $role = AdminRole::factory()->create(['name' => 'Auditors']);

        $this->actingAs($admin, 'admin')->delete(route('admin.roles.destroy', $role))->assertRedirect();

        $entry = AuditLog::query()->where('event', 'deleted')->sole();
        $this->assertSame('Auditors', $entry->details['old']['name']);
        $this->assertSame('Auditors', $entry->subject_label);
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')->post(route('admin.logout'));
        $entry = AuditLog::query()->firstOrFail();

        try {
            $entry->update(['actor_name' => 'someone else']);
            $this->fail('An audit entry was changed.');
        } catch (LogicException) {
        }

        try {
            $entry->delete();
            $this->fail('An audit entry was deleted.');
        } catch (LogicException) {
        }

        $this->assertDatabaseHas('audit_logs', ['id' => $entry->id, 'event' => 'logout']);
    }

    public function test_the_log_page_is_read_only_and_needs_the_permission(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->post(route('admin.logout'));

        $this->actingAs($admin, 'admin')->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee(__('audit.events.logout'));
        $this->actingAs($admin, 'admin')->get(route('admin.audit-logs.index', ['event' => 'created', 'area' => 'portal', 'from' => '2026-01-01', 'to' => 'bad']))
            ->assertOk()
            ->assertSee(__('audit.empty'));

        $this->actingAs($admin, 'admin')->delete('/admin/audit-logs')->assertMethodNotAllowed();

        $this->actingAs(Admin::factory()->withRole()->create(), 'admin')->get(route('admin.audit-logs.index'))->assertForbidden();
    }

    // ───── Developer account ─────

    public function test_the_developer_holds_every_permission_and_is_hidden_from_staff(): void
    {
        $developer = $this->developer();
        $admin = Admin::factory()->create(['name' => 'Visible boss']);

        $this->assertTrue($developer->is_developer);
        foreach (AdminPermission::cases() as $permission) {
            $this->assertTrue($developer->hasPermission($permission));
        }

        $this->actingAs($admin, 'admin')->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Visible boss')
            ->assertDontSee('dev@safora.test');
        $this->actingAs($admin, 'admin')->get(route('admin.staff.edit', $developer))->assertNotFound();
        $this->actingAs($admin, 'admin')->post(route('admin.staff.password', $developer))->assertNotFound();
        $this->assertFalse($admin->can('update', $developer));
    }

    public function test_nothing_the_developer_does_is_recorded(): void
    {
        $developer = $this->developer();
        $client = Client::factory()->create();
        ClientUser::factory()->for($client)->create();
        $category = SectorCategory::factory()->create();

        $this->post(route('admin.login.store'), ['email' => 'dev@safora.test', 'password' => 'nope']);
        $this->post(route('admin.login.store'), ['email' => 'dev@safora.test', 'password' => 'DevPass123'])->assertRedirect();
        $this->assertAuthenticatedAs($developer, 'admin');

        $this->post(route('admin.clients.store'), $this->clientForm($category))->assertRedirect();
        $this->post(route('admin.clients.impersonate', $client))->assertRedirect(route('portal.home'));
        $this->post(route('admin.logout'));

        $this->assertSame(0, AuditLog::query()->count());
        $this->assertSame(0, $client->activityLogs()->count());
        $this->assertSame(0, Client::query()->where('source', ClientSource::Admin)->sole()->activityLogs()->count());
    }

    // ───── Admin in a client's portal ─────

    public function test_portal_work_by_an_admin_is_recorded_as_the_admin(): void
    {
        $this->seed(PlanSeeder::class);
        $client = Client::factory()->active()->create();
        $owner = ClientUser::factory()->for($client)->create(['name' => 'Yahia']);
        ClientBranch::factory()->for($client)->create();
        Subscription::factory()->for($client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $admin = Admin::factory()->create(['name' => 'Mona Admin']);

        $this->actingAs($admin, 'admin')->post(route('admin.clients.impersonate', $client));
        $this->post(route('portal.team.roles.store'), ['name' => 'Auditor', 'permissions' => ['records.view']])
            ->assertRedirect(route('portal.team.index'));
        $this->post(route('portal.logout'))->assertRedirect(route('admin.clients.show', $client));

        $entered = AuditLog::query()->where('event', 'impersonated')->sole();
        $this->assertTrue($entered->actor->is($admin));
        $this->assertSame($client->getMorphClass(), $entered->subject_type);

        $created = AuditLog::query()->where('event', 'created')->where('subject_type', (new ClientRole)->getMorphClass())->sole();
        $this->assertTrue($created->actor->is($admin));
        $this->assertSame('Mona Admin', $created->actor_name);
        $this->assertSame(AuditLog::AREA_PORTAL, $created->area);
        $this->assertSame($client->id, $created->client_id);

        $left = AuditLog::query()->where('event', 'impersonation_ended')->sole();
        $this->assertTrue($left->actor->is($admin));

        $this->assertSame(0, AuditLog::query()->where('actor_type', $owner->getMorphClass())->count());
        $this->assertSame(0, AuditLog::query()->where('subject_type', $owner->getMorphClass())->count());

        $timeline = $client->activityLogs()->where('event', 'role_created')->sole();
        $this->assertTrue($timeline->actor->is($admin));
        $this->assertSame('Mona Admin', $timeline->actor_name);
    }

    public function test_an_admin_can_open_a_client_without_users_and_reuses_one_account(): void
    {
        $client = Client::factory()->create();
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->post(route('admin.clients.impersonate', $client))->assertRedirect(route('portal.home'));
        $this->post(route('portal.logout'));
        $this->actingAs($admin, 'admin')->post(route('admin.clients.impersonate', $client));

        $this->assertSame(1, $client->supportAccounts()->count());
        $this->assertSame(0, $client->users()->count());
    }

    public function test_support_accounts_cannot_sign_in_from_the_portal(): void
    {
        $client = Client::factory()->active()->create();
        $account = ClientUser::supportAccountFor($client, Admin::factory()->create());
        $account->assignOwnPassword('Known12345')->save();

        $this->post(route('portal.login.store'), ['email' => $account->email, 'password' => 'Known12345'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('client');
    }

    public function test_the_developer_command_never_takes_over_a_staff_account(): void
    {
        $staff = Admin::factory()->create(['email' => 'boss@safora.test']);

        $this->artisan('safora:developer', ['email' => 'boss@safora.test', '--password' => 'DevPass123', '--no-interaction' => true])
            ->assertFailed();

        $this->assertFalse($staff->fresh()->is_developer);
    }
}
