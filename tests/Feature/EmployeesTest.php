<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClientPermission;
use App\Enums\EmployeeCategory;
use App\Enums\EmployeeStanding;
use App\Enums\TrainingAudience;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TrainingCourse;
use App\Notifications\SaforaNotice;
use App\Services\Employees\EmployeeRegister;
use App\Services\Employees\EmployeeService;
use App\Services\PortalSession;
use Database\Seeders\DemoEmployeeSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Portal «العاملون والشهادات»: employees, health certificates and training per branch, the expiry
 * alerts, the course library (admin) and the read-only overview for SAFORA staff and agents.
 */
class EmployeesTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientBranch $otherBranch;

    private ClientUser $owner;

    private ClientUser $manager;

    private ClientUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create(['name' => 'الرياض']);
        $this->otherBranch = ClientBranch::factory()->for($this->client)->create(['name' => 'جدة']);
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $roles = ClientRole::createDefaultsFor($this->client);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        $this->manager = ClientUser::factory()->forBranch($this->branch, $roles['branch_manager'])->create();
        $this->user = ClientUser::factory()->forBranch($this->branch, $roles['branch_user'])->create();
    }

    private function as(ClientUser $user, ?ClientBranch $branch = null): static
    {
        return $this->actingAs($user, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    private function course(string $code): TrainingCourse
    {
        return TrainingCourse::query()->library()->where('code', $code)->firstOrFail();
    }

    public function test_the_migration_seeds_the_course_library_and_grants_the_default_roles(): void
    {
        $this->assertSame(7, TrainingCourse::query()->library()->count());
        $this->assertTrue($this->manager->hasPermission(ClientPermission::EmployeesManage));
        $this->assertTrue($this->user->hasPermission(ClientPermission::EmployeesView));
        $this->assertFalse($this->user->hasPermission(ClientPermission::EmployeesManage));
    }

    public function test_a_manager_adds_an_employee_with_a_health_certificate(): void
    {
        Storage::fake('local');

        $this->as($this->manager)->post(route('portal.employees.store'), [
            'name' => 'أحمد علي',
            'job_title' => 'طاهٍ',
            'category' => EmployeeCategory::FoodHandler->value,
            'handles_food' => '1',
            'national_id' => '2456789012',
            'certificate' => ['number' => 'HC-123', 'issuer' => 'أمانة الرياض', 'issued_on' => today()->subMonth()->toDateString(), 'expires_on' => today()->addYear()->toDateString()],
            'certificate_file' => UploadedFile::fake()->create('cert.pdf', 120, 'application/pdf'),
        ])->assertRedirect(route('portal.employees.show', 'EMP-001'));

        $employee = Employee::query()->where('code', 'EMP-001')->firstOrFail();
        $this->assertSame($this->branch->id, $employee->branch_id);
        $this->assertSame('••••9012', $employee->maskedNationalId());
        $this->assertNotSame('2456789012', DB::table('employees')->value('national_id'));

        $certificate = $employee->certificates()->firstOrFail();
        $this->assertSame('HC-123', $certificate->number);
        Storage::disk('local')->assertExists($certificate->file_path);
        $this->assertTrue(ActivityLog::query()->where('client_id', $this->client->id)->where('event', 'employee_added')->exists());

        $this->as($this->manager)->get(route('portal.employees.show', $employee))
            ->assertOk()->assertSee('أحمد علي')->assertSee('••••9012')->assertDontSee('2456789012');
        $this->as($this->user)->get(route('portal.employees.certificates.file', [$employee, $certificate]))->assertOk();
    }

    public function test_an_employee_has_an_english_name_and_job_title(): void
    {
        $this->as($this->manager)->post(route('portal.employees.store'), [
            'name' => 'أحمد علي', 'name_en' => 'Ahmed Ali',
            'job_title' => 'طاهٍ', 'job_title_en' => 'Cook',
            'category' => EmployeeCategory::FoodHandler->value,
            'handles_food' => '1',
        ])->assertRedirect(route('portal.employees.show', 'EMP-001'));

        $employee = Employee::query()->where('code', 'EMP-001')->firstOrFail();
        $this->assertSame(['أحمد علي', 'Ahmed Ali', 'طاهٍ', 'Cook'], [$employee->typed('name'), $employee->name_en, $employee->typed('job_title'), $employee->job_title_en]);

        $this->as($this->manager)->get(route('portal.employees.show', $employee))->assertSee('أحمد علي')->assertDontSee('Ahmed Ali');
        $this->as($this->manager)->withSession([PortalSession::BRANCH_KEY => $this->branch->id, 'locale' => 'en'])
            ->get(route('portal.employees.show', $employee))->assertSee('Ahmed Ali')->assertSee('Cook')->assertDontSee('أحمد علي');

        // The edit form keeps each language in its own field, whatever the interface language.
        $this->as($this->manager)->withSession([PortalSession::BRANCH_KEY => $this->branch->id, 'locale' => 'en'])
            ->get(route('portal.employees.edit', $employee))->assertSee('name="name" value="أحمد علي"', false)->assertSee('name="name_en" value="Ahmed Ali"', false);

        $stored = ActivityLog::query()->where('event', 'employee_added')->sole()->properties['name'];
        $this->assertSame(['ar' => 'أحمد علي', 'en' => 'Ahmed Ali'], array_intersect_key($stored, ['ar' => 1, 'en' => 1]));
    }

    public function test_standing_follows_the_certificate_and_the_required_courses(): void
    {
        $employee = Employee::factory()->forBranch($this->branch)->create(['name' => 'سعيد']);
        $register = app(EmployeeRegister::class);

        $summary = $register->summarize($employee->fresh());
        $this->assertSame(EmployeeStanding::Missing, $summary->certificateStanding);
        $this->assertTrue($summary->foodBlocked());
        $this->assertSame(3, $summary->requiredCount());

        EmployeeHealthCertificate::factory()->for($employee)->expiringIn(10)->create(['client_id' => $this->client->id]);
        foreach (['TRN-01', 'TRN-02', 'TRN-05'] as $code) {
            EmployeeTraining::factory()->for($employee)->create(['client_id' => $this->client->id, 'training_course_id' => $this->course($code)->id]);
        }

        $summary = $register->summarize($employee->fresh());
        $this->assertSame(EmployeeStanding::Expiring, $summary->certificateStanding);
        $this->assertSame(EmployeeStanding::Expiring, $summary->standing);
        $this->assertFalse($summary->foodBlocked());
        $this->assertSame(3, $summary->heldCount());

        $employee->update(['is_food_safety_officer' => true]);
        $this->assertSame(4, $register->summarize($employee->fresh())->requiredCount());
    }

    public function test_the_list_filters_by_standing_and_shows_the_officer_banner(): void
    {
        $expired = Employee::factory()->forBranch($this->branch)->create(['name' => 'منتهي الشهادة']);
        EmployeeHealthCertificate::factory()->for($expired)->expiringIn(-3)->create(['client_id' => $this->client->id]);
        $valid = Employee::factory()->forBranch($this->branch)->create(['name' => 'شهادته سارية', 'handles_food' => false, 'category' => EmployeeCategory::Administrative]);
        EmployeeHealthCertificate::factory()->for($valid)->create(['client_id' => $this->client->id]);
        EmployeeTraining::factory()->for($valid)->create(['client_id' => $this->client->id, 'training_course_id' => $this->course('TRN-01')->id]);
        Employee::factory()->forBranch($this->otherBranch)->create(['name' => 'موظف جدة']);

        $this->as($this->user)->get(route('portal.employees.index'))
            ->assertOk()->assertSee('منتهي الشهادة')->assertSee('شهادته سارية')->assertDontSee('موظف جدة')
            ->assertSee(__('employees.flag.food_blocked'))
            ->assertSee(__('employees.banner.no_officer', ['branches' => 'الرياض']));

        $this->as($this->user)->get(route('portal.employees.index', ['tab' => 'expired']))
            ->assertOk()->assertSee('منتهي الشهادة')->assertDontSee('شهادته سارية');

        $soon = Employee::factory()->forBranch($this->branch)->create(['name' => 'تنتهي قريباً بلا دورات']);
        EmployeeHealthCertificate::factory()->for($soon)->expiringIn(12)->create(['client_id' => $this->client->id]);
        $this->as($this->user)->get(route('portal.employees.index', ['tab' => 'expiring']))
            ->assertOk()->assertSee('تنتهي قريباً بلا دورات')->assertDontSee('منتهي الشهادة');
    }

    public function test_branch_users_can_read_but_not_change_and_never_see_other_branches(): void
    {
        $employee = Employee::factory()->forBranch($this->branch)->create();
        $elsewhere = Employee::factory()->forBranch($this->otherBranch)->create();

        $this->as($this->user)->get(route('portal.employees.show', $employee))->assertOk();
        $this->as($this->user)->get(route('portal.employees.create'))->assertForbidden();
        $this->as($this->user)->post(route('portal.employees.certificates.store', $employee), ['number' => 'X1', 'expires_on' => today()->addYear()->toDateString()])->assertForbidden();
        $this->as($this->manager)->get(route('portal.employees.show', $elsewhere))->assertNotFound();

        $otherClient = Employee::factory()->create();
        $this->as($this->owner)->get(route('portal.employees.show', $otherClient))->assertNotFound();
    }

    public function test_changes_need_the_employees_branch_to_be_open(): void
    {
        $employee = Employee::factory()->forBranch($this->otherBranch)->create();

        $this->as($this->owner, $this->branch)->patch(route('portal.employees.status', $employee))->assertForbidden();
        $this->as($this->owner, $this->otherBranch)->patch(route('portal.employees.status', $employee))->assertRedirect();
        $this->assertFalse($employee->fresh()->active);
    }

    public function test_a_training_expires_from_the_course_validity(): void
    {
        $employee = Employee::factory()->forBranch($this->branch)->create();
        $course = $this->course('TRN-03');

        $this->as($this->manager)->post(route('portal.employees.trainings.store', $employee), [
            'training_course_id' => $course->id,
            'trained_on' => '2026-01-10',
            'result' => 'passed',
            'provider' => 'مركز التدريب',
        ])->assertRedirect(route('portal.employees.show', $employee));

        $this->assertSame('2029-01-10', $employee->trainings()->firstOrFail()->expires_on->toDateString());
    }

    public function test_a_group_session_records_one_training_per_attendee_of_the_open_branch(): void
    {
        Storage::fake('local');
        $first = Employee::factory()->forBranch($this->branch)->create();
        $second = Employee::factory()->forBranch($this->branch)->create();
        $elsewhere = Employee::factory()->forBranch($this->otherBranch)->create();

        $this->as($this->manager)->post(route('portal.employees.session.store'), [
            'training_course_id' => $this->course('TRN-02')->id,
            'trained_on' => today()->toDateString(),
            'attendees' => [$first->id => 'passed', $second->id => 'failed', $elsewhere->id => 'passed'],
            'file' => UploadedFile::fake()->create('attendance.pdf', 50, 'application/pdf'),
        ])->assertRedirect(route('portal.employees.matrix'));

        $records = EmployeeTraining::query()->get();
        $this->assertCount(2, $records);
        $this->assertSame(1, $records->pluck('session_code')->unique()->count());
        $this->assertSame(1, $records->pluck('file_path')->unique()->count());
        $this->assertSame('failed', $records->firstWhere('employee_id', $second->id)->result);

        app(EmployeeService::class)->deleteTraining($records->first());
        Storage::disk('local')->assertExists($records->last()->file_path);
    }

    public function test_the_matrix_print_and_export_render(): void
    {
        $employee = Employee::factory()->forBranch($this->branch)->create(['name' => 'ليلى']);
        EmployeeHealthCertificate::factory()->for($employee)->create(['client_id' => $this->client->id]);

        $this->as($this->user)->get(route('portal.employees.matrix'))->assertOk()->assertSee('ليلى')->assertSee('TRN-01');
        $this->as($this->user)->get(route('portal.employees.print'))->assertOk()->assertSee('ليلى');
        $export = $this->as($this->user)->get(route('portal.employees.export'));
        $export->assertOk();
        $this->assertStringContainsString('ليلى', $export->streamedContent());
    }

    public function test_owners_add_company_courses_and_others_cannot(): void
    {
        $payload = ['name' => ['ar' => 'سلامة الآلات'], 'validity_months' => 6, 'audience' => TrainingAudience::Everyone->value, 'active' => '1'];

        $this->as($this->manager)->post(route('portal.employees.courses.store'), $payload)->assertForbidden();
        $this->as($this->owner)->post(route('portal.employees.courses.store'), $payload)->assertRedirect(route('portal.employees.courses.index'));

        $course = TrainingCourse::query()->where('client_id', $this->client->id)->firstOrFail();
        $this->assertSame('CT-01', $course->code);
        $this->as($this->owner)->put(route('portal.employees.courses.update', $this->course('TRN-01')->id), $payload)->assertNotFound();

        $employee = Employee::factory()->forBranch($this->branch)->create();
        $this->assertArrayHasKey($course->id, app(EmployeeRegister::class)->summarize($employee)->courses);
    }

    public function test_expiry_alerts_go_once_per_stage_to_owners_and_branch_managers(): void
    {
        Notification::fake();
        $employee = Employee::factory()->forBranch($this->branch)->create();
        EmployeeHealthCertificate::factory()->for($employee)->expiringIn(20)->create(['client_id' => $this->client->id]);

        $this->artisan('safora:employees:expiry-alerts')->assertSuccessful();
        Notification::assertSentTo([$this->owner, $this->manager], SaforaNotice::class, fn (SaforaNotice $notice): bool => $notice->key === 'employee_document_expiring');
        Notification::assertNotSentTo($this->user, SaforaNotice::class);
        Notification::assertSentTimes(SaforaNotice::class, 2);

        $this->artisan('safora:employees:expiry-alerts')->assertSuccessful();
        Notification::assertSentTimes(SaforaNotice::class, 2);

        $this->travel(15)->days();
        $this->artisan('safora:employees:expiry-alerts')->assertSuccessful();
        Notification::assertSentTimes(SaforaNotice::class, 4);

        $this->travel(10)->days();
        $this->artisan('safora:employees:expiry-alerts')->assertSuccessful();
        Notification::assertSentTo($this->owner, SaforaNotice::class, fn (SaforaNotice $notice): bool => $notice->key === 'employee_document_expired');
    }

    public function test_expiry_alerts_name_an_expiring_course_in_the_reader_language(): void
    {
        $employee = Employee::factory()->forBranch($this->branch)->create();
        EmployeeTraining::factory()->for($employee)->create([
            'training_course_id' => $this->course('TRN-01')->id,
            'expires_on' => today()->addDays(5),
        ]);

        $this->artisan('safora:employees:expiry-alerts')->assertSuccessful();

        $notice = $this->owner->notifications()->sole();
        $this->assertSame('employee_document_expiring', $notice->data['key']);
        $this->assertSame($this->course('TRN-01')->getTranslation('name', 'ar'), SaforaNotice::localizedParams($notice->data['params'])['document']);
    }

    public function test_a_renewed_certificate_stops_the_alerts(): void
    {
        Notification::fake();
        $employee = Employee::factory()->forBranch($this->branch)->create();
        EmployeeHealthCertificate::factory()->for($employee)->expiringIn(5)->create(['client_id' => $this->client->id]);
        EmployeeHealthCertificate::factory()->for($employee)->expiringIn(365)->create(['client_id' => $this->client->id]);

        $this->artisan('safora:employees:expiry-alerts')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_the_sidebar_badges_expired_certificates(): void
    {
        $employee = Employee::factory()->forBranch($this->branch)->create();
        EmployeeHealthCertificate::factory()->for($employee)->expiringIn(-1)->create(['client_id' => $this->client->id]);

        $this->as($this->manager)->get(route('portal.home'))
            ->assertOk()->assertSee(route('portal.employees.index'), false)->assertSee(__('employees.home.title'));
        $this->assertSame([$this->client->id => 1], app(EmployeeRegister::class)->expiredCertificateCounts([$this->client->id]));
    }

    public function test_the_admin_edits_the_course_library_and_the_alert_window(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->get(route('admin.haccp.trainings.index'))->assertOk()->assertSee('TRN-07');
        $this->actingAs($admin, 'admin')->post(route('admin.haccp.trainings.store'), [
            'name' => ['ar' => 'الحفاظ على سلسلة التبريد', 'en' => 'Cold chain'],
            'validity_months' => 24,
            'audience' => TrainingAudience::FoodHandlers->value,
            'active' => '1',
        ])->assertRedirect(route('admin.haccp.trainings.index'));
        $this->assertTrue(TrainingCourse::query()->library()->where('code', 'TRN-08')->exists());

        $this->actingAs($admin, 'admin')->put(route('admin.haccp.trainings.settings'), ['alert_days' => 45])->assertRedirect();
        $this->assertSame(45, app(EmployeeRegister::class)->alertDays());

        $own = TrainingCourse::factory()->forClient($this->client)->create();
        $this->actingAs($admin, 'admin')->put(route('admin.haccp.trainings.update', $own), ['name' => ['ar' => 'x'], 'audience' => 'optional'])->assertNotFound();
    }

    public function test_admins_and_the_clients_agent_see_the_overview(): void
    {
        $agent = Agent::factory()->create();
        $this->client->update(['agent_id' => $agent->id]);
        $employee = Employee::factory()->forBranch($this->branch)->create(['is_food_safety_officer' => true, 'name' => 'مسؤول الجودة']);
        EmployeeHealthCertificate::factory()->for($employee)->expiringIn(-5)->create(['client_id' => $this->client->id]);

        $this->actingAs(Admin::factory()->create(), 'admin')->get(route('admin.clients.show', $this->client))
            ->assertOk()->assertSee(__('employees.card.title'))->assertSee('مسؤول الجودة');
        $this->actingAs($agent, 'agent')->get(route('agent.clients.show', $this->client))
            ->assertOk()->assertSee(__('employees.card.title'));
        $this->actingAs($agent, 'agent')->get(route('agent.clients.index'))
            ->assertOk()->assertSee(trans_choice('employees.card.expired_marker', 1, ['count' => 1]));
    }

    public function test_the_course_catalogue_and_course_page_show_who_holds_and_who_misses_a_course(): void
    {
        $holder = Employee::factory()->forBranch($this->branch)->create(['name' => 'سلمى الحاصلة', 'handles_food' => true]);
        $missing = Employee::factory()->forBranch($this->branch)->create(['name' => 'هاني الناقص', 'handles_food' => true]);
        app(EmployeeService::class)->addTraining($holder, $this->course('TRN-02'), ['trained_on' => today()->subMonth()->toDateString()], $this->manager);

        $this->as($this->user)->get(route('portal.employees.courses.index'))
            ->assertOk()->assertSee('TRN-02')->assertSee(__('employees.courses.coverage', ['covered' => 1, 'required' => 2]))
            ->assertSee(route('portal.employees.courses.show', 'TRN-02'), false);

        $this->as($this->user)->get(route('portal.employees.courses.show', 'TRN-02'))
            ->assertOk()->assertSee($this->course('TRN-02')->topicList()[0])
            ->assertSeeInOrder([__('employees.courses.holders_title'), 'سلمى الحاصلة', __('employees.courses.missing_title'), 'هاني الناقص']);

        $other = TrainingCourse::factory()->forClient(Client::factory()->create())->create();
        $this->as($this->user)->get(route('portal.employees.courses.show', $other->code))->assertNotFound();
    }

    public function test_the_certificates_page_shows_a_card_per_employee(): void
    {
        $valid = Employee::factory()->forBranch($this->branch)->create(['name' => 'منى السارية']);
        EmployeeHealthCertificate::factory()->for($valid)->expiringIn(200)->create(['client_id' => $this->client->id, 'number' => '5550001112']);
        Employee::factory()->forBranch($this->branch)->create(['name' => 'رامي بلا شهادة']);
        Employee::factory()->forBranch($this->otherBranch)->create(['name' => 'موظف فرع آخر']);

        $this->as($this->user)->get(route('portal.employees.certificates.index'))
            ->assertOk()->assertSee('5550001112')->assertSee(__('employees.certificates.days_left', ['days' => 200]))
            ->assertSeeInOrder(['رامي بلا شهادة', 'منى السارية'])->assertSee(__('employees.certificates.none'))
            ->assertDontSee('موظف فرع آخر');
    }

    public function test_course_cards_keep_a_description_topics_and_a_cover(): void
    {
        $payload = [
            'name' => ['ar' => 'سلامة الآلات'], 'description' => ['ar' => 'وصف قصير'], 'topics' => ['ar' => "أول\nثاني"],
            'hours' => 6, 'icon' => 'fa-flask', 'color' => 'rose', 'audience' => 'optional', 'active' => '1',
        ];

        $this->as($this->owner)->post(route('portal.employees.courses.store'), [...$payload, 'icon' => 'fa-skull'])->assertSessionHasErrors('icon');
        $this->as($this->owner)->post(route('portal.employees.courses.store'), $payload)->assertRedirect();

        $course = TrainingCourse::query()->where('client_id', $this->client->id)->firstOrFail();
        $this->assertSame(['أول', 'ثاني'], $course->topicList());
        $this->assertSame(6, $course->hours);
        $this->assertSame('fa-flask', $course->coverIcon());
        $this->assertSame(TrainingCourse::COVERS['rose'], $course->coverClasses());
        $this->assertSame(16, $this->course('TRN-03')->hours);
    }

    public function test_the_demo_seeder_gives_every_company_fifteen_employees_once(): void
    {
        Employee::factory()->forBranch($this->branch)->create();

        $this->seed(DemoEmployeeSeeder::class);
        $this->seed(DemoEmployeeSeeder::class);

        $this->assertSame(DemoEmployeeSeeder::PER_CLIENT, Employee::query()->where('client_id', $this->client->id)->count());
        $this->assertSame(1, TrainingCourse::query()->where('client_id', $this->client->id)->count());
        $this->assertGreaterThan(20, EmployeeTraining::query()->where('client_id', $this->client->id)->count());
        $this->assertTrue(Employee::query()->where('client_id', $this->client->id)->where('is_food_safety_officer', true)->exists());

        $summaries = app(EmployeeRegister::class)->summaries(Employee::query()->where('client_id', $this->client->id)->with(['certificates', 'trainings'])->get(), $this->client);
        $standings = $summaries->map(fn ($row) => $row->certificateStanding)->countBy(fn (EmployeeStanding $standing): string => $standing->value);
        $this->assertGreaterThanOrEqual(1, $standings['missing'] ?? 0);
        $this->assertGreaterThanOrEqual(1, $standings['expired'] ?? 0);
        $this->assertGreaterThanOrEqual(1, $standings['expiring'] ?? 0);
    }
}
