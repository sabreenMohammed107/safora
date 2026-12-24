<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ViolationStatus;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Violation;
use App\Notifications\SaforaNotice;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Portal «المخالفات»: an employee reports, the branch manager is notified and records the corrective action.
 */
class ViolationsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    private ClientUser $manager;

    private ClientUser $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create(['name' => 'الرياض']);
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $roles = ClientRole::createDefaultsFor($this->client);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        $this->manager = ClientUser::factory()->forBranch($this->branch, $roles['branch_manager'])->create();
        $this->employee = ClientUser::factory()->forBranch($this->branch, $roles['branch_user'])->create();
    }

    private function as(ClientUser $user, ?ClientBranch $branch = null): static
    {
        return $this->actingAs($user, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $extra = []): array
    {
        return [
            'violator_number' => 'EMP-204',
            'occurred_at' => now()->subMinutes(30)->format('Y-m-d\TH:i'),
            'location' => 'منطقة التحضير',
            'description' => 'عامل بدون قفازات أثناء تقطيع الدجاج.',
            'immediate_action' => 'تم إيقافه وتغيير القفازات.',
            ...$extra,
        ];
    }

    public function test_an_employee_reports_a_violation_with_media_and_the_managers_are_notified(): void
    {
        Storage::fake('local');
        Notification::fake();
        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $otherManager = ClientUser::factory()->forBranch($otherBranch, $this->manager->clientRole)->create();

        $this->as($this->employee)->get(route('portal.violations.create'))->assertOk()->assertSee(__('violations.fields.violator_number'));

        $response = $this->as($this->employee)->post(route('portal.violations.store'), $this->payload([
            'media' => [UploadedFile::fake()->image('gloves.jpg'), UploadedFile::fake()->create('clip.mp4', 900, 'video/mp4')],
        ]));

        $violation = Violation::query()->sole();
        $response->assertRedirect(route('portal.violations.show', $violation));
        $this->assertSame('VIO-0001', $violation->code);
        $this->assertSame($this->branch->id, $violation->branch_id);
        $this->assertSame(ViolationStatus::Open, $violation->status);
        $this->assertCount(2, $violation->media);
        Storage::disk('local')->assertExists($violation->media[0]['path']);
        $this->assertTrue(Violation::isVideo($violation->media[1]));
        $this->assertTrue(ActivityLog::query()->where('event', 'violation_reported')->exists());

        Notification::assertSentTo([$this->owner, $this->manager], SaforaNotice::class);
        Notification::assertNotSentTo([$this->employee, $otherManager], SaforaNotice::class);

        $this->as($this->employee)->get(route('portal.violations.show', $violation))->assertOk()->assertSee('EMP-204')->assertSee(__('violations.awaiting'));
        $this->as($this->employee)->get(route('portal.violations.media', [$violation, 0]))->assertOk();
        $this->as($this->employee)->get(route('portal.violations.media', [$violation, 5]))->assertNotFound();
    }

    public function test_the_manager_records_the_corrective_action_and_the_reporter_is_told(): void
    {
        Notification::fake();
        $violation = Violation::factory()->create(['branch_id' => $this->branch->id, 'client_id' => $this->client->id, 'reported_by' => $this->employee->id]);

        $this->as($this->manager)->get(route('portal.violations.index'))->assertOk()->assertSee($violation->code);
        $this->as($this->manager)->get(route('portal.violations.show', $violation))->assertSee(__('violations.resolve_title'));

        $this->as($this->employee)->put(route('portal.violations.resolve', $violation), ['corrective_action' => 'x'])->assertForbidden();

        $this->as($this->manager)->put(route('portal.violations.resolve', $violation), ['corrective_action' => 'تدريب العامل وإنذار كتابي.'])
            ->assertRedirect(route('portal.violations.show', $violation))->assertSessionHas('status');

        $violation->refresh();
        $this->assertSame(ViolationStatus::Closed, $violation->status);
        $this->assertSame($this->manager->id, $violation->resolved_by);
        Notification::assertSentTo($this->employee, SaforaNotice::class, fn (SaforaNotice $notice): bool => $notice->key === 'violation_resolved');

        $this->as($this->manager)->put(route('portal.violations.resolve', $violation), ['corrective_action' => 'مرة ثانية'])->assertSessionHas('error');
        $this->assertSame('تدريب العامل وإنذار كتابي.', $violation->refresh()->corrective_action);
    }

    public function test_reporters_see_only_their_own_and_other_branches_or_companies_are_hidden(): void
    {
        $colleague = ClientUser::factory()->forBranch($this->branch, $this->employee->clientRole)->create();
        $mine = Violation::factory()->create(['branch_id' => $this->branch->id, 'client_id' => $this->client->id, 'reported_by' => $this->employee->id]);
        $theirs = Violation::factory()->create(['branch_id' => $this->branch->id, 'client_id' => $this->client->id, 'reported_by' => $colleague->id]);
        $foreign = Violation::factory()->create();

        $this->as($this->employee)->get(route('portal.violations.index'))->assertSee($mine->code)->assertDontSee($theirs->code);
        $this->as($this->employee)->get(route('portal.violations.show', $theirs))->assertNotFound();
        $this->as($this->manager)->get(route('portal.violations.show', $foreign))->assertNotFound();

        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $elsewhere = Violation::factory()->create(['branch_id' => $otherBranch->id, 'client_id' => $this->client->id]);
        $this->as($this->manager)->get(route('portal.violations.show', $elsewhere))->assertNotFound();
        $this->as($this->owner, $otherBranch)->get(route('portal.violations.show', $elsewhere))->assertOk();
    }

    public function test_validation_and_permissions(): void
    {
        $this->as($this->employee)->post(route('portal.violations.store'), $this->payload(['violator_number' => '', 'media' => [UploadedFile::fake()->create('virus.exe', 10)]]))
            ->assertSessionHasErrors(['violator_number', 'media.0']);
        $this->as($this->employee)->post(route('portal.violations.store'), $this->payload(['occurred_at' => now()->addDay()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('occurred_at');

        $role = $this->employee->clientRole;
        $role->update(['permissions' => []]);
        $this->as($this->employee)->get(route('portal.violations.index'))->assertForbidden();
        $this->as($this->employee)->post(route('portal.violations.store'), $this->payload())->assertForbidden();
        $this->assertSame(0, Violation::query()->count());

        $this->as($this->owner)->get(route('portal.home'))->assertSee(route('portal.violations.index'));
    }
}
