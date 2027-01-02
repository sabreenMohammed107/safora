<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClientPermission;
use App\Enums\ClientSource;
use App\Enums\MonitoringApproval as ApprovalMode;
use App\Enums\MonitoringFrequency;
use App\Enums\MonitoringTaskState;
use App\Enums\ProductDisposition;
use App\Enums\SectorSource;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\GeneralHazard;
use App\Models\MonitoringApproval;
use App\Models\MonitoringPoint;
use App\Models\MonitoringReading;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\Subscription;
use App\Services\Monitoring\MonitoringAlerts;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\Monitoring\MonitoringEvaluator;
use App\Services\PortalSession;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoMonitoringSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Daily monitoring (portal «المراقبة اليومية»): the control points of the branch plans, the quality
 * officer's round with the live verdict and the deviation decisions, holds, corrections, the manager's
 * follow-up and optional sign-off, the settings, the escalating alerts and the admin / agent views.
 */
class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientBranch $otherBranch;

    private ClientUser $owner;

    private ClientUser $manager;

    private ClientUser $officer;

    private ClientUser $user;

    private Product $product;

    /** Point key of the pasteurisation CCP (≥ 72 °C for ≥ 15 s). */
    private string $ccp;

    /** Point key of the chilling OPRP (≤ 4 °C). */
    private string $oprp;

    protected function setUp(): void
    {
        parent::setUp();

        // Sunday 3 January 2027, 10:00 in Riyadh.
        $this->travelTo(CarbonImmutable::parse('2027-01-03 10:00', 'Asia/Riyadh'));

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create(['name' => 'الرياض', 'monitoring_rounds' => ['08:00', '12:00', '16:00']]);
        $this->otherBranch = ClientBranch::factory()->for($this->client)->create(['name' => 'جدة']);
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $roles = ClientRole::createDefaultsFor($this->client);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        $this->manager = ClientUser::factory()->forBranch($this->branch, $roles['branch_manager'])->create();
        $this->officer = ClientUser::factory()->forBranch($this->branch, $roles['quality_officer'])->create(['name' => 'مسؤول الجودة']);
        $this->user = ClientUser::factory()->forBranch($this->branch, $roles['branch_user'])->create();

        $this->product = Product::factory()->create(['code' => 'PRD-0001', 'name' => ['ar' => 'حليب مبستر', 'en' => 'Pasteurised milk']]);
        $pasteurising = ProductStage::factory()->for($this->product)->create(['code' => 'P001-S01', 'sequence' => 1, 'name' => ['ar' => 'البسترة']]);
        $chilling = ProductStage::factory()->for($this->product)->create(['code' => 'P001-S02', 'sequence' => 2, 'name' => ['ar' => 'التبريد']]);
        $pathogens = GeneralHazard::factory()->create(['code' => 'LH-01', 'name' => ['ar' => 'ممرضات']]);

        $ccp = StageHazard::factory()->for($pasteurising, 'stage')->for($pathogens)->create(['severity' => 5, 'likelihood' => 3, 'plan_class' => StageHazardClass::Ccp]);
        StageCriticalLimit::factory()->for($ccp)->create(['code' => '001-LC-0001-1', 'card' => '001-LC-0001', 'option_no' => 1, 'correction' => ['ar' => 'إعادة البسترة']]);
        $oprp = StageHazard::factory()->for($chilling, 'stage')->for($pathogens)->create(['severity' => 3, 'likelihood' => 3, 'plan_class' => StageHazardClass::Oprp]);
        StageCriticalLimit::factory()->for($oprp)->create([
            'code' => '001-LC-0002-1', 'card' => '001-LC-0002', 'option_no' => 1, 'control_class' => StageHazardClass::Oprp,
            'operator' => '<=', 'target_value' => 4, 'value2' => null, 'time_operator' => null, 'time_value' => null, 'time_unit' => null,
        ]);

        $this->branch->products()->attach($this->product);
        $this->ccp = MonitoringPoint::keyOf($this->product->id, 'P001-S01', 'LH-01');
        $this->oprp = MonitoringPoint::keyOf($this->product->id, 'P001-S02', 'LH-01');
    }

    private function as(ClientUser $user, ?ClientBranch $branch = null): static
    {
        return $this->actingAs($user, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    private function board(): MonitoringBoard
    {
        return app(MonitoringBoard::class);
    }

    /**
     * @param  array<string, array<string, mixed>>  $entries
     */
    private function round(array $entries, ?ClientUser $user = null): TestResponse
    {
        return $this->as($user ?? $this->officer)->post(route('portal.monitoring.round.store'), ['entries' => $entries]);
    }

    public function test_the_default_roles_get_the_monitoring_permissions(): void
    {
        $this->assertTrue($this->officer->hasPermission(ClientPermission::MonitoringRecord));
        $this->assertFalse($this->officer->hasPermission(ClientPermission::MonitoringManage));
        $this->assertTrue($this->manager->hasPermission(ClientPermission::MonitoringManage));
        $this->assertFalse($this->manager->hasPermission(ClientPermission::MonitoringRecord));
        $this->assertTrue($this->user->hasPermission(ClientPermission::MonitoringView));
        $this->assertFalse($this->user->hasPermission(ClientPermission::MonitoringRecord));
    }

    public function test_the_control_points_come_from_the_branch_product_plans(): void
    {
        $points = $this->board()->points($this->branch);

        $this->assertSame([$this->ccp, $this->oprp], $points->pluck('key')->all());
        $this->assertSame(['CCP', 'OPRP'], $points->pluck('cls')->all());

        $this->as($this->officer)->get(route('portal.monitoring.index'))
            ->assertOk()
            ->assertSee('حليب مبستر')
            ->assertSee('≥ 72 °C · ≥ 15 s')
            ->assertSee('≤ 4 °C')
            ->assertSee(__('monitoring.frequency.round'));

        $this->as($this->owner, $this->otherBranch)->get(route('portal.monitoring.index'))
            ->assertOk()
            ->assertSee(__('monitoring.empty.title'));
    }

    public function test_the_evaluator_judges_numeric_timed_and_text_limits(): void
    {
        $limit = ['op' => '>=', 'v1' => 72, 'v2' => null, 'top' => '>=', 'tv' => 15];

        $this->assertTrue(MonitoringEvaluator::within($limit, 72.0, 15.0, null));
        $this->assertFalse(MonitoringEvaluator::within($limit, 71.9, 20.0, null));
        $this->assertFalse(MonitoringEvaluator::within($limit, 75.0, 10.0, null));
        $this->assertSame('time_value', MonitoringEvaluator::missing($limit, 75.0, null, null));
        $this->assertTrue(MonitoringEvaluator::within(['op' => 'range', 'v1' => 2, 'v2' => 8], 5.0, null, null));
        $this->assertFalse(MonitoringEvaluator::within(['op' => 'range', 'v1' => 2, 'v2' => 8], 9.0, null, null));
        $this->assertSame('conforms', MonitoringEvaluator::missing(['op' => 'Validated'], null, null, null));
        $this->assertFalse(MonitoringEvaluator::within(['op' => 'Validated'], null, null, false));
    }

    public function test_the_quality_officer_records_a_round_and_empty_rows_are_skipped(): void
    {
        $this->round([
            $this->ccp => ['value' => '75', 'time_value' => '15', 'batch' => 'B-01'],
            $this->oprp => ['value' => ''],
        ])->assertRedirect(route('portal.monitoring.tasks'))->assertSessionHas('status');

        $reading = MonitoringReading::query()->sole();
        $this->assertSame('MR-00001', $reading->code);
        $this->assertTrue($reading->within_limit);
        $this->assertSame('B-01', $reading->batch);
        $this->assertSame('001-LC-0001-1', $reading->limit_code);
        $this->assertEquals(72, $reading->limit['v1'], 'The limit is kept with the reading.');
        $this->assertSame($this->officer->id, $reading->recorded_by);

        $this->round([$this->oprp => ['value' => '']])->assertSessionHasErrors('entries');
    }

    public function test_a_deviation_needs_the_immediate_action_and_the_product_decision(): void
    {
        $this->round([$this->ccp => ['value' => '70', 'time_value' => '15']])
            ->assertSessionHasErrors(["entries.{$this->ccp}.immediate_action", "entries.{$this->ccp}.disposition"]);
        $this->assertSame(0, MonitoringReading::query()->count());

        $this->round([$this->ccp => ['value' => '70', 'time_value' => '15', 'immediate_action' => 'إعادة البسترة', 'disposition' => 'hold', 'quantity' => '200 L']])
            ->assertRedirect(route('portal.monitoring.tasks'));

        $reading = MonitoringReading::query()->sole();
        $this->assertFalse($reading->within_limit);
        $this->assertTrue($reading->isOnHold());
        $this->assertSame('200 L', $reading->quantity);
        $this->assertSame('monitoring_deviation', $this->client->activityLogs()->latest('id')->value('event'));
        $this->assertSame(1, $this->manager->notifications()->count(), 'The branch manager follows up the deviation.');
        $this->assertSame(0, $this->officer->notifications()->count(), 'Who recorded it is not notified.');

        $this->as($this->officer)->get(route('portal.monitoring.index'))->assertSee(__('monitoring.hold.title'));
    }

    public function test_the_quality_officer_decides_a_held_product_and_the_manager_only_notes(): void
    {
        $this->round([$this->ccp => ['value' => '70', 'time_value' => '15', 'immediate_action' => 'عزل', 'disposition' => 'hold']]);
        $reading = MonitoringReading::query()->sole();

        $this->as($this->manager)->put(route('portal.monitoring.readings.release', $reading), ['decision' => 'release'])->assertForbidden();
        $this->as($this->manager)->put(route('portal.monitoring.readings.note', $reading), ['manager_note' => 'راجعوا الفرن'])->assertRedirect();

        $this->as($this->officer)->put(route('portal.monitoring.readings.release', $reading), ['decision' => 'rework', 'release_note' => 'أعيدت البسترة'])->assertRedirect();

        $reading->refresh();
        $this->assertFalse($reading->isOnHold());
        $this->assertSame(ProductDisposition::Rework, $reading->release_disposition);
        $this->assertSame($this->officer->id, $reading->released_by);
        $this->assertSame('راجعوا الفرن', $reading->manager_note);

        $this->as($this->officer)->put(route('portal.monitoring.readings.release', $reading), ['decision' => 'destroy'])->assertSessionHasErrors();
    }

    public function test_tasks_follow_the_round_times_and_the_grace_minutes(): void
    {
        $states = fn (): array => collect($this->board()->tasks($this->branch, MonitoringBoard::today()))
            ->filter(fn ($task): bool => $task->point->key === $this->ccp)
            ->mapWithKeys(fn ($task): array => [$task->time() => $task->state])->all();

        $this->assertSame(['08:00' => MonitoringTaskState::Late, '12:00' => MonitoringTaskState::Upcoming, '16:00' => MonitoringTaskState::Upcoming], $states());

        $this->round([$this->ccp => ['value' => '75', 'time_value' => '20']]);
        $this->board()->forget($this->branch);

        $this->assertSame(MonitoringTaskState::Done, $states()['08:00']);

        $this->travelTo(CarbonImmutable::parse('2027-01-03 12:10', 'Asia/Riyadh'));
        $this->assertSame(MonitoringTaskState::Due, $states()['12:00'], 'Within the 30 grace minutes.');

        $this->as($this->officer)->get(route('portal.monitoring.tasks'))->assertOk()->assertSee(__('monitoring.tasks.round_at', ['time' => '12:00']));
    }

    public function test_frequencies_give_the_times_a_point_is_due(): void
    {
        $point = fn (MonitoringFrequency $frequency, ?int $hours = null, int $weekday = 0) => MonitoringPoint::query()->updateOrCreate(
            ['branch_id' => $this->branch->id, 'product_id' => $this->product->id, 'stage_code' => 'P001-S01', 'hazard_code' => 'LH-01'],
            ['client_id' => $this->client->id, 'active' => true, 'frequency' => $frequency, 'hours' => $hours, 'weekday' => $weekday],
        );
        $slots = function (): array {
            $this->board()->forget($this->branch);
            $row = $this->board()->point($this->branch, $this->product->id, 'P001-S01', 'LH-01');

            return array_map(fn (CarbonImmutable $at): string => $at->format('H:i'), $this->board()->slots($row, MonitoringBoard::today(), ['08:00', '12:00', '16:00']));
        };

        $point(MonitoringFrequency::Hours, 3);
        $this->assertSame(['08:00', '11:00', '14:00'], $slots());
        $point(MonitoringFrequency::Daily);
        $this->assertSame(['08:00'], $slots());
        $point(MonitoringFrequency::Weekly, weekday: 1);
        $this->assertSame([], $slots(), 'Due on Mondays; today is Sunday.');
    }

    public function test_the_library_frequency_is_the_default_until_the_branch_changes_it(): void
    {
        StageCriticalLimit::query()->where('code', '001-LC-0002-1')->update(['monitoring_frequency' => 'hours', 'monitoring_hours' => 4]);

        $row = $this->board()->point($this->branch, $this->product->id, 'P001-S02', 'LH-01');
        $this->assertSame(MonitoringFrequency::Hours, $row->frequency);
        $this->assertSame(4, $row->hours);
    }

    public function test_a_branch_keeps_following_the_library_frequency_until_it_chooses_its_own(): void
    {
        $this->as($this->manager)->put(route('portal.monitoring.settings.update'), [
            'rounds' => ['08:00'], 'late_minutes' => 30,
            'points' => [$this->ccp => ['active' => '1', 'frequency' => ''], $this->oprp => ['active' => '1', 'frequency' => 'daily']],
        ])->assertRedirect();

        StageCriticalLimit::query()->update(['monitoring_frequency' => 'hours', 'monitoring_hours' => 4]);
        $this->board()->forget($this->branch);
        $points = $this->board()->points($this->branch)->keyBy('key');

        $this->assertSame([MonitoringFrequency::Hours, 4], [$points[$this->ccp]->frequency, $points[$this->ccp]->hours], 'Saving the settings did not pin the point.');
        $this->assertTrue($points[$this->ccp]->followsLibrary());
        $this->assertSame(MonitoringFrequency::Daily, $points[$this->oprp]->frequency, 'The branch\'s own choice stays.');

        $this->as($this->manager)->get(route('portal.monitoring.settings'))->assertOk()->assertSee(__('monitoring.settings.library_default', ['frequency' => MonitoringFrequency::Hours->label(4)]));
    }

    public function test_readings_lock_at_the_end_of_the_day_without_a_sign_off(): void
    {
        $this->round([$this->ccp => ['value' => '75', 'time_value' => '15']]);
        $reading = MonitoringReading::query()->sole();

        $this->as($this->officer)->put(route('portal.monitoring.readings.correct', $reading), ['value' => '76', 'time_value' => '15'])->assertSessionHasErrors('reason');
        $this->as($this->officer)->put(route('portal.monitoring.readings.correct', $reading), ['value' => '76', 'time_value' => '15', 'reason' => 'خطأ كتابة'])->assertRedirect();
        $this->assertEquals(76, $reading->fresh()->value);
        $this->assertEquals(75, $reading->fresh()->corrections[0]['before']['value']);

        $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'Asia/Riyadh'));
        $this->assertTrue($this->board()->isLocked($reading->fresh()));
        $this->as($this->officer)->put(route('portal.monitoring.readings.correct', $reading), ['value' => '77', 'time_value' => '15', 'reason' => 'متأخر'])->assertForbidden();
        $this->as($this->manager)->put(route('portal.monitoring.readings.correct', $reading), ['value' => '77', 'time_value' => '15', 'reason' => 'تصحيح المدير'])->assertRedirect();
        $this->assertCount(2, $reading->fresh()->corrections);
    }

    public function test_a_manager_signs_off_a_day_and_its_records_lock(): void
    {
        $this->client->update(['monitoring_approval' => ApprovalMode::Daily]);
        $this->round([$this->ccp => ['value' => '75', 'time_value' => '15']]);
        $reading = MonitoringReading::query()->sole();

        $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'Asia/Riyadh'));
        $this->assertFalse($this->board()->isLocked($reading->fresh()), 'With a sign-off, the day stays open until signed.');

        $this->as($this->manager)->get(route('portal.monitoring.review', ['tab' => 'approval']))->assertOk()->assertSee('2027-01-03');

        $this->as($this->manager)->post(route('portal.monitoring.review.approve'), ['starts_on' => '2027-01-03', 'ends_on' => '2027-01-03'])->assertRedirect();
        $approval = MonitoringApproval::query()->sole();
        $this->assertSame($this->manager->id, $approval->approved_by);
        $this->assertTrue($this->board()->isLocked($reading->fresh()));
        $this->assertSame('monitoring_approved', $this->client->activityLogs()->latest('id')->value('event'));

        $this->as($this->manager)->post(route('portal.monitoring.review.approve'), ['starts_on' => '2027-01-03', 'ends_on' => '2027-01-03'])->assertSessionHasErrors();
        $this->as($this->officer)->post(route('portal.monitoring.review.approve'), ['starts_on' => '2027-01-03', 'ends_on' => '2027-01-03'])->assertForbidden();
    }

    public function test_the_weekly_sign_off_covers_the_week_ending_on_the_chosen_day(): void
    {
        $this->client->update(['monitoring_approval' => ApprovalMode::Weekly, 'monitoring_approval_day' => 4]);

        [$start, $end] = $this->board()->periodOf($this->client->fresh(), MonitoringBoard::today());

        $this->assertSame(['2027-01-01', '2027-01-07'], [$start->toDateString(), $end->toDateString()]);
    }

    public function test_branch_and_company_settings(): void
    {
        $this->as($this->manager)->put(route('portal.monitoring.settings.update'), [
            'rounds' => ['07:00', '13:00'],
            'late_minutes' => 45,
            'officer_id' => $this->officer->id,
            'points' => [
                $this->ccp => ['active' => '1', 'frequency' => 'hours', 'hours' => 2, 'location' => 'خط 1', 'sort' => 1],
                $this->oprp => ['active' => '0', 'frequency' => 'round'],
            ],
        ])->assertRedirect(route('portal.monitoring.settings'));

        $branch = $this->branch->fresh();
        $this->assertSame(['07:00', '13:00'], $branch->monitoring_rounds);
        $this->assertSame(45, $branch->monitoring_late_minutes);
        $this->assertSame($this->officer->id, $branch->monitoring_officer_id);
        $this->assertSame([$this->ccp], $this->board()->points($branch)->pluck('key')->all(), 'The switched-off point leaves the rounds.');
        $this->assertSame('خط 1', $this->board()->points($branch)->first()->location);

        $this->as($this->manager)->put(route('portal.monitoring.settings.update'), ['rounds' => [], 'late_minutes' => 30])->assertSessionHasErrors('rounds');

        $this->as($this->manager)->put(route('portal.monitoring.settings.company'), ['approval' => 'weekly', 'approval_day' => 3])->assertForbidden();
        $this->as($this->owner)->put(route('portal.monitoring.settings.company'), ['approval' => 'weekly', 'approval_day' => 3])->assertRedirect();
        $this->assertSame(ApprovalMode::Weekly, $this->client->fresh()->monitoring_approval);
        $this->assertSame(3, $this->client->fresh()->monitoring_approval_day);
    }

    public function test_who_may_open_which_screen(): void
    {
        $this->as($this->user)->get(route('portal.monitoring.index'))->assertOk();
        $this->as($this->user)->get(route('portal.monitoring.round'))->assertForbidden();
        $this->as($this->user)->get(route('portal.monitoring.review'))->assertForbidden();
        $this->as($this->officer)->get(route('portal.monitoring.round'))->assertOk()->assertSee('حليب مبستر');
        $this->as($this->officer)->get(route('portal.monitoring.settings'))->assertForbidden();
        $this->as($this->manager)->get(route('portal.monitoring.settings'))->assertOk();
        $this->as($this->manager)->get(route('portal.monitoring.show', ['planProduct' => 'PRD-0001', 'stage' => 'P001-S01', 'hazard' => 'LH-01']))->assertOk()->assertSee('CCP-1');
        $this->as($this->manager)->get(route('portal.monitoring.show', ['planProduct' => 'PRD-0001', 'stage' => 'P001-S09', 'hazard' => 'LH-01']))->assertNotFound();

        // All-branches mode compares the branches, read only.
        $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => PortalSession::ALL_BRANCHES])
            ->get(route('portal.monitoring.index'))->assertOk()->assertSee(__('monitoring.compare.open'));
        $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => PortalSession::ALL_BRANCHES])
            ->get(route('portal.monitoring.round'))->assertRedirect(route('portal.monitoring.index'));
    }

    public function test_a_reading_of_another_company_is_not_found(): void
    {
        $this->round([$this->ccp => ['value' => '70', 'time_value' => '15', 'immediate_action' => 'عزل', 'disposition' => 'hold']]);
        $reading = MonitoringReading::query()->sole();

        $other = Client::factory()->active()->create();
        $otherBranch = ClientBranch::factory()->for($other)->create();
        Subscription::factory()->for($other)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $stranger = ClientUser::factory()->for($other)->create();

        $this->as($stranger, $otherBranch)->put(route('portal.monitoring.readings.release', $reading), ['decision' => 'release'])->assertNotFound();
    }

    public function test_a_member_may_cover_extra_branches(): void
    {
        $this->assertFalse($this->officer->coversBranch($this->otherBranch->id));

        $this->officer->update(['extra_branch_ids' => [$this->otherBranch->id]]);
        $officer = $this->officer->fresh();

        $this->assertTrue($officer->coversBranch($this->otherBranch->id));
        $this->assertEqualsCanonicalizing([$this->branch->id, $this->otherBranch->id], $officer->accessibleBranches()->pluck('id')->all());
        $this->assertTrue($this->board()->officers($this->otherBranch)->contains('id', $officer->id));
        $this->as($officer, $this->otherBranch)->get(route('portal.monitoring.index'))->assertOk();
    }

    public function test_alerts_remind_the_officer_then_escalate_once_per_stage(): void
    {
        $alerts = fn (): int => app(MonitoringAlerts::class)->run();

        // 08:35: the 08:00 round is 35 minutes late → the quality officer.
        $this->travelTo(CarbonImmutable::parse('2027-01-03 08:35', 'Asia/Riyadh'));
        $this->assertSame(1, $alerts());
        $this->assertSame('monitoring_late', $this->officer->notifications()->sole()->data['key']);
        $this->assertSame(0, $alerts(), 'Each stage is sent once.');

        // 09:05: an hour late → the manager.
        $this->travelTo(CarbonImmutable::parse('2027-01-03 09:05', 'Asia/Riyadh'));
        $this->assertSame(1, $alerts());
        $this->assertSame(1, $this->manager->notifications()->count());

        // 11:05: the reading counts as missed once the next round opens, and the owner is told.
        $this->travelTo(CarbonImmutable::parse('2027-01-03 11:05', 'Asia/Riyadh'));
        $this->assertSame(1, $alerts());
        $this->assertSame(1, $this->owner->notifications()->count());
    }

    public function test_the_home_card_and_the_sidebar_badge(): void
    {
        $this->round([$this->ccp => ['value' => '70', 'time_value' => '15', 'immediate_action' => 'عزل', 'disposition' => 'hold']]);

        $this->as($this->manager)->get(route('portal.home'))
            ->assertOk()
            ->assertSee(__('monitoring.home.title'))
            ->assertSee(__('monitoring.home.holds', ['count' => 1]))
            ->assertSee(__('portal.nav.monitoring'));
    }

    public function test_admin_and_agent_follow_up(): void
    {
        $agent = Agent::factory()->create();
        $this->client->update(['agent_id' => $agent->id, 'source' => ClientSource::Agent]);
        $this->round([$this->ccp => ['value' => '75', 'time_value' => '15']]);
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->get(route('admin.haccp.monitoring.index'))
            ->assertOk()
            ->assertSee($this->client->code)
            ->assertSee(__('monitoring.admin.defaults'));
        $this->actingAs($admin, 'admin')->get(route('admin.clients.show', $this->client))
            ->assertOk()
            ->assertSee(__('monitoring.overview.intro'));

        $this->actingAs($admin, 'admin')->put(route('admin.haccp.monitoring.defaults'), ['approval' => 'daily', 'rounds' => '07:00، 11:00', 'late_minutes' => 20])
            ->assertRedirect(route('admin.haccp.monitoring.index'));
        $defaults = $this->board()->defaults();
        $this->assertSame([ApprovalMode::Daily, ['07:00', '11:00'], 20], [$defaults['approval'], $defaults['rounds'], $defaults['late_minutes']]);

        $this->actingAs($agent, 'agent')->get(route('agent.clients.index'))
            ->assertOk()
            ->assertSee(__('monitoring.overview.column'))
            ->assertSee(__('monitoring.overview.today'));
        $this->actingAs($agent, 'agent')->get(route('agent.clients.show', $this->client))
            ->assertOk()
            ->assertSee(__('monitoring.overview.intro'));
    }

    public function test_the_demo_seeder_gives_a_company_two_weeks_of_monitoring(): void
    {
        $this->seed(DemoMonitoringSeeder::class);

        $readings = MonitoringReading::query()->where('branch_id', $this->branch->id)->get();
        $deviations = $readings->where('within_limit', false);

        $this->assertSame(ApprovalMode::Daily, $this->client->fresh()->monitoring_approval);
        $this->assertGreaterThan(40, $readings->count());
        $this->assertSame([$this->officer->id], $readings->pluck('recorded_by')->unique()->values()->all());
        $this->assertSame(13, (int) MonitoringBoard::local($readings->min('recorded_at'))->startOfDay()->diffInDays(MonitoringBoard::today()));
        $this->assertCount(5, $deviations);
        $this->assertTrue($deviations->every(fn (MonitoringReading $reading): bool => $reading->immediate_action !== null && $reading->disposition !== null));
        $this->assertSame(1, $deviations->filter(fn (MonitoringReading $reading): bool => $reading->isOnHold())->count());
        $this->assertSame(1, $deviations->whereNotNull('released_at')->count());
        $this->assertGreaterThan(0, $deviations->whereNotNull('manager_note')->count());
        $this->assertSame(1, $readings->filter(fn (MonitoringReading $reading): bool => $reading->corrections !== null)->count());

        // Signed off up to three days ago; yesterday and the day before still wait for the manager.
        $this->assertGreaterThan(8, MonitoringApproval::query()->where('branch_id', $this->branch->id)->count());
        $this->assertCount(2, $this->board()->pendingPeriods($this->branch));
        $this->assertSame(MonitoringFrequency::Daily, $this->board()->points($this->branch)[1]->frequency);
        $this->assertSame($this->officer->id, $this->branch->fresh()->monitoring_officer_id);

        // History sends nothing, and a second run adds nothing.
        $this->assertDatabaseCount('notifications', 0);
        $this->seed(DemoMonitoringSeeder::class);
        $this->assertSame($readings->count(), MonitoringReading::query()->where('branch_id', $this->branch->id)->count());
    }

    public function test_the_demo_seeder_adds_products_to_a_branch_whose_products_have_no_control_point(): void
    {
        $this->client->extraSectors()->attach($this->product->sector_id, ['source' => SectorSource::Granted]);
        $plain = Product::factory()->create(['sector_id' => $this->product->sector_id]);
        $this->otherBranch->products()->attach($plain);

        $this->seed(DemoMonitoringSeeder::class);

        $this->assertTrue($this->otherBranch->products()->whereKey($this->product->id)->exists());
        $this->assertGreaterThan(0, MonitoringReading::query()->where('branch_id', $this->otherBranch->id)->count());
    }
}
