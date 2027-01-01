<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\ClientPermission;
use App\Enums\MonitoringApproval as ApprovalMode;
use App\Enums\MonitoringFrequency;
use App\Enums\MonitoringTaskState;
use App\Enums\ProductDisposition;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\MonitoringApproval;
use App\Models\MonitoringPoint;
use App\Models\MonitoringReading;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StageCriticalLimit;
use App\Services\Haccp\BranchPlanRows;
use App\Services\Haccp\ProductPlans;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reads of the daily monitoring (portal «المراقبة اليومية»): the control points of a branch (every CCP /
 * OPRP hazard of its product plans, with the branch's settings), the measurements due on a day and where
 * each stands, the approval periods, and whether a reading is locked. Times are in config('safora.timezone').
 */
class MonitoringBoard
{
    public const string SETTING_KEY = 'monitoring';

    /** @var list<string> */
    public const array DEFAULT_ROUNDS = ['08:00', '12:00', '16:00'];

    public const int DEFAULT_LATE_MINUTES = 30;

    /** A reading up to this long before its time still counts for it. */
    public const int EARLY_MINUTES = 60;

    /** Sunday, the first day of the Saudi week. */
    public const int DEFAULT_WEEKDAY = 0;

    /** Thursday, the last working day. */
    public const int DEFAULT_APPROVAL_DAY = 4;

    /** @var array<int, Collection<int, MonitoringPointRow>> */
    private array $points = [];

    /** @var array{approval: ApprovalMode, rounds: list<string>, late_minutes: int}|null */
    private ?array $defaults = null;

    public function __construct(
        private readonly ProductPlans $plans,
        private readonly BranchPlanRows $rows,
    ) {}

    public static function timezone(): string
    {
        return (string) config('safora.timezone', 'Asia/Riyadh');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    public static function local(\DateTimeInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(self::timezone());
    }

    /* ───────────── settings ───────────── */

    /**
     * SAFORA's defaults for companies that have not chosen (admin, «متابعة المراقبة»).
     *
     * @return array{approval: ApprovalMode, rounds: list<string>, late_minutes: int}
     */
    public function defaults(): array
    {
        if ($this->defaults !== null) {
            return $this->defaults;
        }

        $stored = Setting::read(self::SETTING_KEY);

        return $this->defaults = [
            'approval' => ApprovalMode::tryFrom((string) ($stored['approval'] ?? '')) ?? ApprovalMode::None,
            'rounds' => self::cleanRounds($stored['rounds'] ?? null) ?: self::DEFAULT_ROUNDS,
            'late_minutes' => (int) ($stored['late_minutes'] ?? self::DEFAULT_LATE_MINUTES),
        ];
    }

    public function approvalMode(Client $client): ApprovalMode
    {
        return $client->monitoring_approval ?? $this->defaults()['approval'];
    }

    public function approvalDay(Client $client): int
    {
        return $client->monitoring_approval_day ?? self::DEFAULT_APPROVAL_DAY;
    }

    /**
     * The branch's round times, "HH:MM" in order.
     *
     * @return list<string>
     */
    public function rounds(ClientBranch $branch): array
    {
        return self::cleanRounds($branch->monitoring_rounds) ?: $this->defaults()['rounds'];
    }

    public function lateMinutes(ClientBranch $branch): int
    {
        return $branch->monitoring_late_minutes ?? $this->defaults()['late_minutes'];
    }

    /**
     * Valid, distinct "HH:MM" times, sorted.
     *
     * @return list<string>
     */
    public static function cleanRounds(mixed $rounds): array
    {
        return collect(is_array($rounds) ? $rounds : [])
            ->map(fn (mixed $time): string => trim((string) $time))
            ->filter(fn (string $time): bool => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time))
            ->unique()->sort()->values()->all();
    }

    /* ───────────── points ───────────── */

    /**
     * The products the branch makes, in code order.
     *
     * @return Collection<int, Product>
     */
    public function products(ClientBranch $branch): Collection
    {
        return Product::query()
            ->active()
            ->visibleTo($branch->client)
            ->whereIn('id', DB::table('branch_products')->where('branch_id', $branch->id)->select('product_id'))
            ->with(['sector', 'storageType'])
            ->orderBy('code')
            ->get();
    }

    /**
     * Every control point of the branch, in round order (the branch's order, then product and flow).
     *
     * @return Collection<int, MonitoringPointRow>
     */
    public function points(ClientBranch $branch, bool $withInactive = false): Collection
    {
        $all = $this->points[$branch->id] ??= $this->buildPoints($branch);

        return $withInactive ? $all : $all->filter(fn (MonitoringPointRow $row): bool => $row->active)->values();
    }

    public function point(ClientBranch $branch, int $productId, string $stage, string $hazard): ?MonitoringPointRow
    {
        return $this->points($branch, withInactive: true)
            ->first(fn (MonitoringPointRow $row): bool => $row->key === MonitoringPoint::keyOf($productId, $stage, $hazard));
    }

    public function forget(ClientBranch $branch): void
    {
        unset($this->points[$branch->id]);
    }

    /**
     * @return Collection<int, MonitoringPointRow>
     */
    private function buildPoints(ClientBranch $branch): Collection
    {
        $products = $this->products($branch);

        if ($products->isEmpty()) {
            return collect();
        }

        $controls = $this->rows->controlPoints($products, $this->plans->plansFor($branch, $products));
        $settings = MonitoringPoint::query()->where('branch_id', $branch->id)->get()->keyBy(fn (MonitoringPoint $point): string => $point->key());
        $library = StageCriticalLimit::query()
            ->whereIn('code', collect($controls)->pluck('limit.code')->filter()->unique()->values())
            ->get(['code', 'monitoring_frequency', 'monitoring_hours'])
            ->keyBy('code');

        $order = 0;

        return collect($controls)->map(function (array $row) use ($settings, $library, $branch, &$order): MonitoringPointRow {
            $key = MonitoringPoint::keyOf($row['product']->id, $row['stage']['code'], $row['hazard']['hazard']);
            /** @var MonitoringPoint|null $setting */
            $setting = $settings->get($key);
            $default = $library->get($row['limit']['code'] ?? '');
            $libraryFrequency = MonitoringFrequency::tryFrom((string) $default?->monitoring_frequency) ?? MonitoringFrequency::Round;
            $libraryHours = $libraryFrequency === MonitoringFrequency::Hours ? max(1, (int) ($default?->monitoring_hours ?? 2)) : null;
            $frequency = $setting?->frequency ?? $libraryFrequency;

            return new MonitoringPointRow(
                key: $key,
                product: $row['product'],
                stage: $row['stage'],
                hazard: $row['hazard'],
                hazardName: $row['hazardName'],
                number: $row['number'],
                cls: $row['cls'],
                limit: $row['limit'],
                active: $setting?->active ?? true,
                frequency: $frequency,
                hours: $frequency === MonitoringFrequency::Hours ? ($setting?->frequency === null ? $libraryHours : max(1, (int) ($setting->hours ?? 2))) : null,
                weekday: $setting?->weekday ?? self::DEFAULT_WEEKDAY,
                officerId: $setting?->officer_id ?? $branch->monitoring_officer_id,
                location: $setting?->location,
                sort: ($setting?->sort ?: 1000) * 10000 + ++$order,
                setting: $setting,
                libraryFrequency: $libraryFrequency,
                libraryHours: $libraryHours,
            );
        })->sortBy('sort')->values();
    }

    /* ───────────── due measurements ───────────── */

    /**
     * When a point is due on a day (local times).
     *
     * @return list<CarbonImmutable>
     */
    public function slots(MonitoringPointRow $point, CarbonImmutable $day, array $rounds): array
    {
        $day = $day->setTimezone(self::timezone())->startOfDay();
        $times = array_map(fn (string $time): CarbonImmutable => $day->setTimeFromTimeString($time), $rounds);

        if ($times === []) {
            return [];
        }

        $first = $times[0];
        $last = end($times);

        return match ($point->frequency) {
            MonitoringFrequency::Round => $times,
            MonitoringFrequency::Daily => [$first],
            MonitoringFrequency::Weekly => $day->dayOfWeek === $point->weekday ? [$first] : [],
            MonitoringFrequency::Hours => (function () use ($first, $last, $day, $point): array {
                $end = $last->greaterThan($first) ? $last : $day->endOfDay();
                $slots = [];

                for ($at = $first; $at->lessThanOrEqualTo($end); $at = $at->addHours($point->hours ?? 2)) {
                    $slots[] = $at;
                }

                return $slots;
            })(),
        };
    }

    /**
     * Every measurement due in the branch on a day and where it stands now, by time then round order.
     *
     * @param  Collection<int, MonitoringPointRow>|null  $points
     * @param  Collection<int, MonitoringReading>|null  $readings  the branch's readings of that day, if loaded
     * @return list<MonitoringTask>
     */
    public function tasks(ClientBranch $branch, CarbonImmutable $day, ?CarbonImmutable $now = null, ?Collection $points = null, ?Collection $readings = null): array
    {
        $now ??= self::now();
        $day = $day->setTimezone(self::timezone())->startOfDay();
        $points ??= $this->points($branch);
        $rounds = $this->rounds($branch);
        $late = $this->lateMinutes($branch);
        $readings ??= $this->readingsBetween($branch, $day, $day->endOfDay());
        $byPoint = $readings->groupBy(fn (MonitoringReading $reading): string => $reading->pointKey());
        $tasks = [];

        foreach ($points as $point) {
            $slots = $this->slots($point, $day, $rounds);
            $mine = $byPoint->get($point->key, collect())->sortBy('recorded_at')->values();

            foreach ($slots as $index => $slot) {
                $start = $index === 0 ? $slot->subMinutes(self::EARLY_MINUTES)->max($day) : $slot->subMinutes(self::EARLY_MINUTES);
                $end = isset($slots[$index + 1])
                    ? $slots[$index + 1]->subMinutes(self::EARLY_MINUTES)
                    : ($point->frequency === MonitoringFrequency::Weekly ? $day->addDays(7) : $day->addDay());

                if ($index === 0 && $point->frequency !== MonitoringFrequency::Weekly) {
                    $start = $day;
                }

                $reading = $mine->filter(fn (MonitoringReading $item): bool => $item->recorded_at->greaterThanOrEqualTo($start) && $item->recorded_at->lessThan($end))->last();

                $state = match (true) {
                    $reading !== null => $reading->within_limit ? MonitoringTaskState::Done : MonitoringTaskState::Deviation,
                    $now->lessThan($slot) => MonitoringTaskState::Upcoming,
                    $now->lessThan($slot->addMinutes($late)) => MonitoringTaskState::Due,
                    $now->lessThan($end) => MonitoringTaskState::Late,
                    default => MonitoringTaskState::Missed,
                };

                $tasks[] = new MonitoringTask($point, $slot, $start, $end, $state, $reading);
            }
        }

        usort($tasks, fn (MonitoringTask $a, MonitoringTask $b): int => $a->slot <=> $b->slot ?: $a->point->sort <=> $b->point->sort);

        return $tasks;
    }

    /**
     * Counts by state, how many were due by now, how many of those are done, and the share done.
     *
     * @param  list<MonitoringTask>  $tasks
     * @return array{total: int, due: int, done: int, percent: ?int, deviation: int, late: int, missed: int, upcoming: int, open: int}
     */
    public function stats(array $tasks): array
    {
        $count = fn (MonitoringTaskState ...$states): int => count(array_filter($tasks, fn (MonitoringTask $task): bool => in_array($task->state, $states, true)));
        $done = $count(MonitoringTaskState::Done, MonitoringTaskState::Deviation);
        $due = count($tasks) - $count(MonitoringTaskState::Upcoming);

        return [
            'total' => count($tasks),
            'due' => $due,
            'done' => $done,
            'percent' => $due > 0 ? (int) round(100 * min($done, $due) / $due) : null,
            'deviation' => $count(MonitoringTaskState::Deviation),
            'late' => $count(MonitoringTaskState::Late),
            'missed' => $count(MonitoringTaskState::Missed),
            'upcoming' => $count(MonitoringTaskState::Upcoming),
            'open' => $count(MonitoringTaskState::Due, MonitoringTaskState::Late),
        ];
    }

    /**
     * Share of the measurements due over the last days (today so far included) that were taken.
     *
     * @return array{due: int, done: int, percent: ?int, deviations: int}
     */
    public function completion(ClientBranch $branch, int $days = 7): array
    {
        $key = 'monitoring.completion.'.$branch->id.'.'.$days.'.'.self::now()->format('YmdH').intdiv((int) self::now()->format('i'), 15);

        return Cache::remember($key, 900, function () use ($branch, $days): array {
            $now = self::now();
            $points = $this->points($branch);
            $from = self::today()->subDays($days - 1);
            $readings = $this->readingsBetween($branch, $from, $now->endOfDay());
            $byDay = $readings->groupBy(fn (MonitoringReading $reading): string => self::local($reading->recorded_at)->toDateString());
            $due = 0;
            $done = 0;

            for ($day = $from; $day->lessThanOrEqualTo($now); $day = $day->addDay()) {
                $stats = $this->stats($this->tasks($branch, $day, $now, $points, $byDay->get($day->toDateString(), collect())));
                $due += $stats['due'];
                $done += min($stats['done'], $stats['due']);
            }

            return [
                'due' => $due,
                'done' => $done,
                'percent' => $due > 0 ? (int) round(100 * $done / $due) : null,
                'deviations' => $readings->where('within_limit', false)->count(),
            ];
        });
    }

    /**
     * @return Collection<int, MonitoringReading>
     */
    public function readingsBetween(ClientBranch $branch, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return MonitoringReading::query()
            ->where('branch_id', $branch->id)
            ->whereBetween('recorded_at', [$from->utc(), $to->utc()])
            ->with('recorder:id,name,name_en')
            ->orderBy('recorded_at')
            ->get();
    }

    /**
     * Products still on hold per branch (sidebar badge, admin and agent pages).
     *
     * @param  list<int>  $branchIds
     * @return array<int, int> branch id => held readings
     */
    public function holdCounts(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        return MonitoringReading::query()->onHold()->whereIn('branch_id', $branchIds)
            ->selectRaw('branch_id, count(*) as aggregate')->groupBy('branch_id')
            ->pluck('aggregate', 'branch_id')->map(fn (mixed $count): int => (int) $count)->all();
    }

    /**
     * When each branch last recorded a reading.
     *
     * @param  list<int>  $branchIds
     * @return array<int, CarbonImmutable> branch id => local time
     */
    public function lastReadings(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        return MonitoringReading::query()->whereIn('branch_id', $branchIds)
            ->selectRaw('branch_id, max(recorded_at) as last_at')->groupBy('branch_id')
            ->pluck('last_at', 'branch_id')
            ->map(fn (mixed $at): CarbonImmutable => self::local(CarbonImmutable::parse((string) $at, 'UTC')))
            ->all();
    }

    /**
     * Cheap per-company activity for client lists (agent «عملائي», admin follow-up): the last reading,
     * deviations in the last 7 days and products still on hold.
     *
     * @param  list<int>  $clientIds
     * @return array<int, array{last: ?CarbonImmutable, deviations: int, holds: int}>
     */
    public function clientActivity(array $clientIds): array
    {
        if ($clientIds === []) {
            return [];
        }

        $since = self::today()->subDays(6)->utc();
        $rows = MonitoringReading::query()->whereIn('client_id', $clientIds)
            ->selectRaw('client_id, max(recorded_at) as last_at')
            ->selectRaw('sum(case when within_limit = 0 and recorded_at >= ? then 1 else 0 end) as deviations', [$since])
            ->selectRaw('sum(case when disposition = ? and released_at is null then 1 else 0 end) as holds', [ProductDisposition::Hold->value])
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        return collect($clientIds)->mapWithKeys(fn (int $id): array => [$id => [
            'last' => isset($rows[$id]) ? self::local(CarbonImmutable::parse((string) $rows[$id]->last_at, 'UTC')) : null,
            'deviations' => (int) ($rows[$id]->deviations ?? 0),
            'holds' => (int) ($rows[$id]->holds ?? 0),
        ]])->all();
    }

    /**
     * Read-only monitoring overview of a company for the admin and agent client pages: one row per active
     * branch, plus the company totals over the last 7 days.
     *
     * @return array{rows: list<array{branch: ClientBranch, points: int, completion: array{due: int, done: int, percent: ?int, deviations: int}, holds: int, last: ?CarbonImmutable, officer: ?ClientUser}>, percent: ?int, deviations: int, holds: int, points: int, last: ?CarbonImmutable, mode: ApprovalMode}
     */
    public function overview(Client $client): array
    {
        $branches = $client->branches()->where('active', true)->with('monitoringOfficer:id,name,name_en')->orderBy('id')->get();
        $ids = $branches->modelKeys();
        $holds = $this->holdCounts($ids);
        $last = $this->lastReadings($ids);
        $rows = [];

        foreach ($branches as $branch) {
            $branch->setRelation('client', $client);
            $rows[] = [
                'branch' => $branch,
                'points' => $this->points($branch)->count(),
                'completion' => $this->completion($branch),
                'holds' => $holds[$branch->id] ?? 0,
                'last' => $last[$branch->id] ?? null,
                'officer' => $branch->monitoringOfficer,
            ];
        }

        $due = array_sum(array_map(fn (array $row): int => $row['completion']['due'], $rows));
        $done = array_sum(array_map(fn (array $row): int => $row['completion']['done'], $rows));

        return [
            'rows' => $rows,
            'percent' => $due > 0 ? (int) round(100 * $done / $due) : null,
            'deviations' => array_sum(array_map(fn (array $row): int => $row['completion']['deviations'], $rows)),
            'holds' => array_sum($holds),
            'points' => array_sum(array_map(fn (array $row): int => $row['points'], $rows)),
            'last' => $last === [] ? null : collect($last)->max(),
            'mode' => $this->approvalMode($client),
        ];
    }

    /* ───────────── officers ───────────── */

    /**
     * The company users who may record in the branch (quality officers), for the officer pickers.
     *
     * @return Collection<int, ClientUser>
     */
    public function officers(ClientBranch $branch): Collection
    {
        return $branch->client->users()
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (ClientUser $user): bool => $user->coversBranch($branch->id) && $user->hasPermission(ClientPermission::MonitoringRecord))
            ->values();
    }

    /* ───────────── approval and locking ───────────── */

    /**
     * The approval period a local date falls in: that day, or the 7 days ending on the approval weekday.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function periodOf(Client $client, CarbonImmutable $date): array
    {
        $date = $date->setTimezone(self::timezone())->startOfDay();

        if ($this->approvalMode($client) !== ApprovalMode::Weekly) {
            return [$date, $date];
        }

        $end = $date;

        while ($end->dayOfWeek !== $this->approvalDay($client)) {
            $end = $end->addDay();
        }

        return [$end->subDays(6), $end];
    }

    /**
     * Periods that ended (or end today) with readings and no sign-off yet, newest first.
     *
     * @return list<array{starts: CarbonImmutable, ends: CarbonImmutable}>
     */
    public function pendingPeriods(ClientBranch $branch): array
    {
        $client = $branch->client;
        $mode = $this->approvalMode($client);

        if ($mode === ApprovalMode::None) {
            return [];
        }

        $today = self::today();
        $periods = [];
        $cursor = $today;

        for ($i = 0; $i < ($mode === ApprovalMode::Weekly ? 6 : 21); $i++) {
            [$start, $end] = $this->periodOf($client, $cursor);

            if ($end->lessThanOrEqualTo($today)) {
                $periods[$start->toDateString()] = ['starts' => $start, 'ends' => $end];
            }

            $cursor = $start->subDay();
        }

        $approved = MonitoringApproval::query()->where('branch_id', $branch->id)
            ->get(['starts_on', 'ends_on'])
            ->map(fn (MonitoringApproval $approval): string => $approval->starts_on->toDateString().'|'.$approval->ends_on->toDateString())
            ->all();

        return array_values(array_filter($periods, fn (array $period): bool => ! in_array($period['starts']->toDateString().'|'.$period['ends']->toDateString(), $approved, true)
            && MonitoringReading::query()->where('branch_id', $branch->id)
                ->whereBetween('recorded_at', [$period['starts']->utc(), $period['ends']->endOfDay()->utc()])
                ->exists()));
    }

    /**
     * Numbers of a period for the sign-off: measurements due and taken, deviations, holds still open.
     *
     * @return array{due: int, done: int, missed: int, readings: int, deviations: int, holds: int, percent: ?int}
     */
    public function periodSummary(ClientBranch $branch, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $now = self::now();
        $points = $this->points($branch);
        $readings = $this->readingsBetween($branch, $start, $end->endOfDay());
        $byDay = $readings->groupBy(fn (MonitoringReading $reading): string => self::local($reading->recorded_at)->toDateString());
        $due = 0;
        $done = 0;
        $missed = 0;

        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $stats = $this->stats($this->tasks($branch, $day, $now, $points, $byDay->get($day->toDateString(), collect())));
            $due += $stats['due'];
            $done += min($stats['done'], $stats['due']);
            $missed += $stats['missed'];
        }

        return [
            'due' => $due,
            'done' => $done,
            'missed' => $missed,
            'readings' => $readings->count(),
            'deviations' => $readings->where('within_limit', false)->count(),
            'holds' => $readings->filter(fn (MonitoringReading $reading): bool => $reading->isOnHold())->count(),
            'percent' => $due > 0 ? (int) round(100 * $done / $due) : null,
        ];
    }

    /**
     * Whether the reading's day is closed: signed off, or (without sign-off) over.
     */
    public function isLocked(MonitoringReading $reading): bool
    {
        $client = $reading->branch->client;
        $date = self::local($reading->recorded_at)->startOfDay();

        if ($this->approvalMode($client) === ApprovalMode::None) {
            return $date->lessThan(self::today());
        }

        return MonitoringApproval::query()
            ->where('branch_id', $reading->branch_id)
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->whereDate('ends_on', '>=', $date->toDateString())
            ->exists();
    }
}
