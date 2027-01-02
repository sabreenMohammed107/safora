<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ClientPermission;
use App\Enums\ClientStatus;
use App\Enums\ClientUserRole;
use App\Enums\MonitoringApproval as ApprovalMode;
use App\Enums\MonitoringFrequency;
use App\Enums\ProductDisposition;
use App\Enums\StageHazardClass;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\MonitoringReading;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\Monitoring\MonitoringEvaluator;
use App\Services\Monitoring\MonitoringPointRow;
use App\Services\Monitoring\MonitoringService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo «المراقبة اليومية» data for every active company whose portal is open (not expired or unpaid) and
 * whose plan has monitoring: a quality officer and a
 * branch manager per branch (created when the branch has none), products with CCPs for branches that make
 * nothing yet, the company's sign-off (daily / none / weekly in turn), branch rounds and point settings,
 * then the last 14 days of rounds recorded through MonitoringService at their own times: mostly within the
 * limit, a few deviations with the officer's action and product decision (rework, destroy, a hold released
 * the next day, a release after a re-check, a hold still open), a missed round, a partly missed round, the
 * manager's notes, the sign-offs (the last days still waiting) and one correction with a reason. Today gets
 * the rounds that are over 90 minutes old, so the round in progress shows as due or late.
 *
 * History sends no notifications (the 15-minute alerts command takes over from today). Deterministic per
 * company code; a company with 50 readings or more is skipped. Run on a server with
 * `--class=DemoMonitoringSeeder --force`.
 */
class DemoMonitoringSeeder extends Seeder
{
    public const int DAYS = 14;

    /** A company with this many readings already has its demo history. */
    public const int SEEDED_READINGS = 50;

    /** Branches with more control points keep only this many active (the rest can be switched on in the settings). */
    public const int MAX_ACTIVE_POINTS = 40;

    /** Products given to a branch that makes nothing yet. */
    public const int PRODUCTS_FOR_BRANCH_WITHOUT_POINTS = 2;

    /**
     * Days ago → the decision of that day's deviation.
     *
     * @var array<int, ProductDisposition>
     */
    private const array DEVIATIONS = [
        12 => ProductDisposition::Rework,
        8 => ProductDisposition::Destroy,
        6 => ProductDisposition::Hold,
        3 => ProductDisposition::Release,
        2 => ProductDisposition::Hold,
    ];

    /** The day whose hold is released the next morning (the hold of day 2 stays open). */
    private const int RELEASED_HOLD_DAY = 6;

    /** The day whose last round was missed, and the day whose first round was only partly recorded. */
    private const int MISSED_ROUND_DAY = 9;

    private const int PARTIAL_ROUND_DAY = 4;

    /** The day of the reading the manager corrects after it was locked. */
    private const int CORRECTED_DAY = 5;

    /**
     * Quality officers and branch managers: Arabic name, English name.
     *
     * @var array{officer: list<array{0: string, 1: string}>, manager: list<array{0: string, 1: string}>}
     */
    private const array PEOPLE = [
        'officer' => [
            ['هند سعيد الغامدي', 'Hind Saeed Al-Ghamdi'], ['يوسف خالد العنزي', 'Yousef Khalid Al-Anazi'],
            ['أمل ناصر الشمري', 'Amal Nasser Al-Shammari'], ['سلمان فهد الرشيدي', 'Salman Fahad Al-Rashidi'],
            ['دانة محمد السبيعي', 'Dana Mohammed Al-Subaie'], ['عبدالله سامي البلوي', 'Abdullah Sami Al-Balawi'],
        ],
        'manager' => [
            ['م. راكان عبدالعزيز التميمي', 'Eng. Rakan Abdulaziz Al-Tamimi'], ['م. غادة إبراهيم الجهني', 'Eng. Ghada Ibrahim Al-Juhani'],
            ['م. مشعل حمد العسيري', 'Eng. Mishal Hamad Al-Asiri'], ['م. لمى عادل الحارثي', 'Eng. Lama Adel Al-Harthi'],
        ],
    ];

    /**
     * Immediate actions by decision.
     *
     * @var array<string, string>
     */
    private const array ACTIONS = [
        'rework' => 'أُوقف الخط وأُعيدت المعالجة حتى بلوغ الحد، ثم أُعيد القياس وكان ضمن الحد.',
        'destroy' => 'عُزلت الدفعة فوراً وأُتلفت بحضور المشرف، وفُحص الجهاز قبل استئناف الإنتاج.',
        'hold' => 'عُزلت الدفعة بملصق «محجوز» في منطقة منفصلة لحين التحقق وقرار الإفراج.',
        'release' => 'أُعيد القياس بجهاز ثانٍ معاير فكانت القراءة ضمن الحد، وسُجّل فرق الجهاز الأول للمعايرة.',
    ];

    private const array MANAGER_NOTES = [
        'تمت مراجعة الإجراء مع مسؤول الجودة، ويُراجع سبب الانحراف في اجتماع الوردية.',
        'الإجراء مناسب. يُرجى التأكد من معايرة جهاز القياس هذا الأسبوع.',
        'اطلعت على القرار. يُضاف تنبيه للعاملين على الخط بمراقبة الحد عن قرب.',
    ];

    private Randomizer $random;

    private MonitoringBoard $board;

    private MonitoringService $service;

    /** The clock before the seeder moved it (a test's travel, else none). */
    private ?CarbonImmutable $origin = null;

    public function run(): void
    {
        $this->origin = Carbon::getTestNow() ? CarbonImmutable::instance(Carbon::getTestNow()) : null;
        $this->board = app(MonitoringBoard::class);
        $this->service = app(MonitoringService::class);
        $notifications = Notification::getFacadeRoot();
        Notification::fake();

        try {
            Client::query()->where('status', ClientStatus::Active)->orderBy('code')->get()
                ->filter(fn (Client $client): bool => $client->owner !== null && $client->owner->portalBlock() === null
                    && $client->owner->hasPermission(ClientPermission::MonitoringView))
                ->values()
                ->each(function (Client $client, int $index): void {
                    if (MonitoringReading::query()->where('client_id', $client->id)->count() >= self::SEEDED_READINGS) {
                        return;
                    }

                    $this->random = new Randomizer(new Mt19937(crc32('monitoring-'.$client->code)));
                    DB::transaction(fn () => $this->seedClient($client, $index));
                });
        } finally {
            Carbon::setTestNow($this->origin);
            Notification::swap($notifications);
        }
    }

    private function seedClient(Client $client, int $index): void
    {
        $this->at($this->present()->startOfDay()->subDays(self::DAYS + 1)->setTime(10, 0));

        $mode = [ApprovalMode::Daily, ApprovalMode::None, ApprovalMode::Weekly][$index % 3];
        $this->service->saveCompanySettings($client, $mode, $mode === ApprovalMode::Weekly ? MonitoringBoard::DEFAULT_APPROVAL_DAY : null);

        $roles = ClientRole::createDefaultsFor($client);
        $branches = $client->branches()->where('active', true)->orderBy('code')->get();
        $officers = [];

        foreach ($branches as $position => $branch) {
            if ($this->board->points($branch, withInactive: true)->isEmpty()) {
                $this->addProducts($client, $branch);
                $this->board->forget($branch);
            }

            if ($this->board->points($branch, withInactive: true)->isEmpty()) {
                continue;
            }

            $officers[$branch->id] = $this->member($client, $branch, $roles['quality_officer'], ClientPermission::MonitoringRecord, 'officer', $position);
            $manager = $this->member($client, $branch, $roles['branch_manager'], ClientPermission::MonitoringManage, 'manager', $position);

            $this->configure($branch, $officers[$branch->id], $position);
            $this->history($branch, $officers[$branch->id], $manager ?? $client->owner, $mode);
        }

        // One officer also covers the company's other branches (client_users.extra_branch_ids).
        if (count($officers) > 1) {
            $first = ClientUser::query()->find(array_values($officers)[0]->id);
            $first?->update(['extra_branch_ids' => array_values(array_diff(array_keys($officers), [$first->branch_id]))]);
        }
    }

    /* ───────────── setup ───────────── */

    /**
     * Products of the company's sectors with a numeric CCP limit, for a branch with no control point yet.
     */
    private function addProducts(Client $client, ClientBranch $branch): void
    {
        $candidates = Product::query()->active()->visibleTo($client)
            ->whereIn('sector_id', $client->allowedSectors()->pluck('id'))
            ->whereHas('stages.hazards', fn ($hazard) => $hazard->where('plan_class', StageHazardClass::Ccp)
                ->whereHas('criticalLimits', fn ($limit) => $limit->whereIn('operator', ['>=', '<=', 'range'])->whereNotNull('target_value')))
            ->orderBy('code')
            ->limit(60)
            ->pluck('id')
            ->all();

        if ($candidates === []) {
            return;
        }

        $chosen = array_slice($this->random->shuffleArray($candidates), 0, self::PRODUCTS_FOR_BRANCH_WITHOUT_POINTS);
        $branch->products()->syncWithoutDetaching($chosen);
    }

    /**
     * The branch's member with the permission, or a new one with the role.
     */
    private function member(Client $client, ClientBranch $branch, ClientRole $role, ClientPermission $permission, string $kind, int $position): ?ClientUser
    {
        $existing = $client->users()->where('role', ClientUserRole::Member)->where('active', true)->orderBy('id')->get()
            ->first(fn (ClientUser $user): bool => $user->coversBranch($branch->id) && $user->hasPermission($permission));

        if ($existing !== null) {
            return $existing;
        }

        $people = self::PEOPLE[$kind];
        [$name, $nameEn] = $people[(crc32($client->code) + $position) % count($people)];

        return $client->users()->create([
            'branch_id' => $branch->id,
            'client_role_id' => $role->id,
            'name' => $name,
            'name_en' => $nameEn,
            'email' => $this->email($client, $branch, $kind === 'officer' ? 'quality' : 'manager'),
            'role' => ClientUserRole::Member,
            'password' => DemoClientSeeder::PASSWORD,
            'locale' => 'ar',
            'active' => true,
        ]);
    }

    private function email(Client $client, ClientBranch $branch, string $prefix): string
    {
        $local = $prefix.'.'.strtolower(str_replace('-', '', $branch->code));
        $domain = str_contains((string) $client->email, '@') ? substr((string) $client->email, strpos((string) $client->email, '@') + 1) : '';
        $email = $local.'@'.$domain;

        if ($domain === '' || ClientUser::query()->where('email', $email)->exists()) {
            $email = $local.'.'.strtolower(str_replace('-', '', $client->code)).'@demo.safora.test';
        }

        return $email;
    }

    /**
     * Round times, grace, the default officer and the points: most follow SAFORA's frequency, one is
     * measured once a day, one every 4 hours; each has a place; past MAX_ACTIVE_POINTS they are switched off.
     */
    private function configure(ClientBranch $branch, ClientUser $officer, int $position): void
    {
        $points = $this->board->points($branch, withInactive: true)->values();
        $settings = [];

        foreach ($points as $number => $point) {
            $settings[$point->key] = [
                'active' => $number < self::MAX_ACTIVE_POINTS ? '1' : '0',
                'frequency' => match ($number) {
                    1 => MonitoringFrequency::Daily->value,
                    3 => MonitoringFrequency::Hours->value,
                    default => '',
                },
                'hours' => 4,
                'location' => $this->location($point),
                'sort' => 0,
            ];
        }

        $rounds = $position % 2 === 0 ? [] : ['09:00', '13:00', '17:00'];
        $this->service->saveBranchSettings($branch, $rounds, $position % 2 === 0 ? null : 45, $officer->id, $settings);
        $this->board->forget($branch);
        $branch->refresh();
    }

    private function location(MonitoringPointRow $point): string
    {
        $stage = $point->stageName();

        return match (true) {
            str_contains($stage, 'استلام') => 'منطقة الاستلام',
            str_contains($stage, 'تبريد') || str_contains($stage, 'تخزين') || str_contains($stage, 'حفظ') => 'غرفة التبريد 1',
            str_contains($stage, 'تجميد') => 'غرفة التجميد',
            str_contains($stage, 'طهي') || str_contains($stage, 'خبز') || str_contains($stage, 'قلي') || str_contains($stage, 'شوي') || str_contains($stage, 'بستر') => 'خط الطهي',
            str_contains($stage, 'تعبئة') || str_contains($stage, 'تغليف') => 'منطقة التعبئة',
            default => 'منطقة التحضير',
        };
    }

    /* ───────────── history ───────────── */

    private function history(ClientBranch $branch, ClientUser $officer, ClientUser $manager, ApprovalMode $mode): void
    {
        $points = $this->board->points($branch);
        $rounds = $this->board->rounds($branch);
        $employees = Employee::query()->where('branch_id', $branch->id)->where('active', true)->pluck('id')->all();
        $now = $this->present();
        $today = $now->startOfDay();
        $deviations = [];
        $corrected = null;

        for ($ago = self::DAYS - 1; $ago >= 0; $ago--) {
            $day = $today->subDays($ago);
            $groups = [];

            foreach ($points as $point) {
                foreach ($this->board->slots($point, $day, $rounds) as $slot) {
                    $groups[$slot->format('H:i')]['slot'] = $slot;
                    $groups[$slot->format('H:i')]['points'][] = $point;
                }
            }

            ksort($groups);
            $times = array_keys($groups);
            $deviationAt = isset(self::DEVIATIONS[$ago]) ? $times[$this->random->getInt(0, count($times) - 1)] ?? null : null;

            foreach ($groups as $time => $group) {
                /** @var CarbonImmutable $slot */
                $slot = $group['slot'];
                $recordedAt = $slot->addMinutes($this->random->getInt(0, 20));

                if ($recordedAt->greaterThan($now->subMinutes(90))
                    || ($ago === self::MISSED_ROUND_DAY && $time === end($times))) {
                    continue;
                }

                $roundPoints = $group['points'];

                if ($ago === self::PARTIAL_ROUND_DAY && $time === $times[0] && count($roundPoints) > 3) {
                    $roundPoints = array_slice($roundPoints, 0, (int) ceil(count($roundPoints) / 2));
                }

                $deviating = $time === $deviationAt ? $roundPoints[$this->random->getInt(0, count($roundPoints) - 1)]->key : null;
                $entries = [];

                foreach ($roundPoints as $point) {
                    $entries[$point->key] = $point->key === $deviating
                        ? $this->deviation($point, self::DEVIATIONS[$ago], $day)
                        : $this->reading($point, $day, $employees);
                }

                $this->at($recordedAt);
                $readings = $this->service->recordRound($branch, $officer, $entries);

                foreach ($readings as $reading) {
                    if (! $reading->within_limit) {
                        $deviations[$ago] = $reading;
                    } elseif ($ago === self::CORRECTED_DAY && $corrected === null && $reading->value !== null) {
                        $corrected = $reading;
                    }
                }
            }
        }

        $this->followUp($branch, $officer, $manager, $mode, $deviations, $corrected);
    }

    /**
     * A reading within the limit.
     *
     * @param  list<int>  $employees
     * @return array<string, mixed>
     */
    private function reading(MonitoringPointRow $point, CarbonImmutable $day, array $employees): array
    {
        $limit = $point->limit;
        $entry = ['batch' => $this->batch($point, $day)];

        if ($employees !== [] && $this->random->getInt(0, 1) === 1) {
            $entry['employee_id'] = $employees[$this->random->getInt(0, count($employees) - 1)];
        }

        if (! MonitoringEvaluator::isNumeric($limit)) {
            return [...$entry, 'conforms' => '1'];
        }

        $v1 = (float) $limit['v1'];
        $step = $this->step($v1);
        $value = match ($limit['op']) {
            '>=' => $v1 + $step,
            '<=' => $v1 - $step,
            default => $this->between($v1, (float) ($limit['v2'] ?? $v1)),
        };

        return [...$entry, 'value' => round($value, 1), ...$this->time($limit, true)];
    }

    /**
     * A reading outside the limit with the officer's action and decision.
     *
     * @return array<string, mixed>
     */
    private function deviation(MonitoringPointRow $point, ProductDisposition $decision, CarbonImmutable $day): array
    {
        $limit = $point->limit;
        $correction = trim(PlanSlice::text(is_array($limit['corr'] ?? null) ? $limit['corr'] : null));
        $entry = [
            'batch' => $this->batch($point, $day),
            'immediate_action' => $correction !== '' && $decision === ProductDisposition::Rework ? $correction : self::ACTIONS[$decision->value],
            'disposition' => $decision->value,
            'quantity' => $this->random->getInt(4, 40).' كجم',
        ];

        if (! MonitoringEvaluator::isNumeric($limit)) {
            return [...$entry, 'conforms' => '0'];
        }

        $v1 = (float) $limit['v1'];
        $miss = max(0.2, abs($v1) * $this->random->getInt(3, 8) / 100);
        $value = match ($limit['op']) {
            '>=' => $v1 - $miss,
            '<=' => $v1 + $miss,
            default => (float) ($limit['v2'] ?? $v1) + $miss,
        };

        return [...$entry, 'value' => round($value, 1), ...$this->time($limit, true)];
    }

    /**
     * The time of a limit that has one, within it.
     *
     * @param  array<string, mixed>  $limit
     * @return array<string, float>
     */
    private function time(array $limit, bool $within): array
    {
        if (! MonitoringEvaluator::needsTime($limit)) {
            return [];
        }

        $tv = (float) $limit['tv'];
        $step = max(1, (int) round($tv * $this->random->getInt(5, 30) / 100));

        return ['time_value' => match ($limit['top']) {
            '>=', '>' => $tv + $step,
            default => max(0, $tv - $step),
        }];
    }

    private function step(float $v1): float
    {
        return abs($v1) >= 1 ? abs($v1) * $this->random->getInt(2, 12) / 100 + 0.2 : $this->random->getInt(1, 5) / 100;
    }

    private function between(float $low, float $high): float
    {
        return $high > $low ? $low + ($high - $low) * $this->random->getInt(20, 80) / 100 : $low;
    }

    private function batch(MonitoringPointRow $point, CarbonImmutable $day): string
    {
        return ($point->product->batch_code ?: str_replace('PRD-', 'B', $point->product->code)).'-'.$day->format('ymd');
    }

    /* ───────────── follow-up ───────────── */

    /**
     * The manager's notes, the released hold, the sign-offs and the correction.
     *
     * @param  array<int, MonitoringReading>  $deviations  by days ago
     */
    private function followUp(ClientBranch $branch, ClientUser $officer, ClientUser $manager, ApprovalMode $mode, array $deviations, ?MonitoringReading $corrected): void
    {
        $today = $this->present()->startOfDay();
        $notes = 0;

        foreach ($deviations as $ago => $reading) {
            if ($ago === self::RELEASED_HOLD_DAY) {
                $this->at($today->subDays($ago - 1)->setTime(9, 15));
                $this->service->release($reading, $officer, ProductDisposition::Release, 'أظهرت نتيجة الفحص المخبري مطابقة الدفعة، فأُفرج عنها.');
            }

            if (($ago > 1 && $reading->disposition !== ProductDisposition::Hold) || $ago === self::RELEASED_HOLD_DAY) {
                $this->at(MonitoringBoard::local($reading->recorded_at)->addHours(2));
                $this->service->note($reading, $manager, self::MANAGER_NOTES[$notes++ % count(self::MANAGER_NOTES)]);
            }
        }

        $this->approvals($branch, $manager, $mode);

        if ($corrected !== null) {
            $this->at($today->subDays(self::CORRECTED_DAY - 1)->setTime(11, 0));
            $limit = $corrected->limit;
            $value = round((float) $corrected->value + (($limit['op'] ?? '>=') === '<=' ? -0.3 : 0.3), 1);

            $time = $corrected->time_value !== null ? (float) $corrected->time_value : null;

            if (! MonitoringEvaluator::within($limit, $value, $time, null)) {
                return;
            }

            $this->service->correct($corrected, $manager, [
                'value' => $value,
                'time_value' => $time,
                'batch' => $corrected->batch,
            ], 'أُدخل الرقم خطأً أثناء الجولة، وصُحّح من سجل جهاز القياس.');
        }
    }

    /**
     * Signs off every waiting period except the latest two days (daily) or the latest week (weekly).
     */
    private function approvals(ClientBranch $branch, ClientUser $manager, ApprovalMode $mode): void
    {
        if ($mode === ApprovalMode::None) {
            return;
        }

        $today = $this->present()->startOfDay();
        $periods = collect($this->board->pendingPeriods($branch))->sortBy(fn (array $period): string => $period['starts']->toDateString())->values();
        $keep = $mode === ApprovalMode::Daily ? 2 : 1;

        foreach ($periods->slice(0, max(0, $periods->count() - $keep)) as $period) {
            $signedAt = $period['ends']->addDay()->setTime(9, 30);

            if ($signedAt->greaterThan($today->setTime(9, 30))) {
                continue;
            }

            $this->at($signedAt);
            $this->service->approve($branch, $manager, $period['starts'], $period['ends'], null);
        }
    }

    /**
     * Back to the real clock (or a test's); returns now in the company's time zone.
     */
    private function present(): CarbonImmutable
    {
        Carbon::setTestNow($this->origin);

        return MonitoringBoard::now();
    }

    private function at(CarbonImmutable $moment): void
    {
        Carbon::setTestNow($moment->utc());
    }
}
