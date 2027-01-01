<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientPermission;
use App\Enums\MonitoringTaskState;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnMonitoring;
use App\Models\ClientBranch;
use App\Models\MonitoringReading;
use App\Models\Product;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\Monitoring\MonitoringPointRow;
use App\Services\Monitoring\MonitoringTask;
use App\Services\PortalSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Portal «المراقبة اليومية»: the branch's control points with today's standing (C1), a point's record with
 * its chart and readings (C3), and today's tasks grouped by round (C5). In "all branches" the main screen
 * compares the branches (read-only).
 */
class MonitoringController extends Controller
{
    use WorksOnMonitoring;

    /** Worst first: the state a point card shows for today. */
    private const array RANK = ['late' => 0, 'deviation' => 1, 'due' => 2, 'missed' => 3, 'done' => 4, 'upcoming' => 5];

    public function __construct(
        private readonly PortalSession $portal,
        private readonly MonitoringBoard $board,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->portal->user();
        $branch = $this->portal->currentBranch();

        if ($branch === null) {
            return view('portal.monitoring.compare', [
                'rows' => $this->portal->branches()->map(fn (ClientBranch $item): array => $this->branchSnapshot($item))->all(),
            ]);
        }

        $points = $this->board->points($branch);
        $tasks = $this->board->tasks($branch, MonitoringBoard::today());
        $byPoint = collect($tasks)->groupBy(fn (MonitoringTask $task): string => $task->point->key);
        $last = MonitoringReading::query()
            ->where('branch_id', $branch->id)
            ->where('recorded_at', '>=', now()->subDays(30))
            ->with('recorder:id,name,name_en')
            ->orderByDesc('recorded_at')
            ->get()
            ->unique(fn (MonitoringReading $reading): string => $reading->pointKey())
            ->keyBy(fn (MonitoringReading $reading): string => $reading->pointKey());
        $holds = MonitoringReading::query()->onHold()->where('branch_id', $branch->id)->with(['product', 'recorder:id,name,name_en'])->orderBy('recorded_at')->get();

        return view('portal.monitoring.index', [
            'branch' => $branch,
            'cards' => $points->map(fn (MonitoringPointRow $point): array => [
                'point' => $point,
                'today' => $this->todayState($byPoint->get($point->key, collect())),
                'next' => $byPoint->get($point->key, collect())->first(fn (MonitoringTask $task): bool => ! $task->state->isDone() && $task->state !== MonitoringTaskState::Missed),
                'last' => $last->get($point->key),
                'held' => $holds->contains(fn (MonitoringReading $reading): bool => $reading->pointKey() === $point->key),
            ])->all(),
            'stats' => $this->board->stats($tasks),
            'holds' => $holds,
            'filter' => in_array($request->query('filter'), ['all', 'CCP', 'OPRP', 'late', 'deviation', 'hold'], true) ? (string) $request->query('filter') : 'all',
            'canRecord' => $user->hasPermission(ClientPermission::MonitoringRecord),
            'canManage' => $user->hasPermission(ClientPermission::MonitoringManage),
            'inactive' => $this->board->points($branch, withInactive: true)->count() - $points->count(),
        ]);
    }

    public function tasks(Request $request): View
    {
        $user = $this->portal->user();
        $branch = $this->monitoringBranch($this->portal);
        $today = MonitoringBoard::today();
        $day = rescue(fn (): CarbonImmutable => CarbonImmutable::createFromFormat('Y-m-d', (string) $request->query('date'), MonitoringBoard::timezone())->startOfDay(), $today, report: false);
        $day = $day->betweenIncluded($today->subDays(6), $today) ? $day : $today;
        $tasks = $this->board->tasks($branch, $day);
        $mine = fn (MonitoringTask $task): bool => $task->point->officerId === null || $task->point->officerId === $user->id;

        return view('portal.monitoring.tasks', [
            'branch' => $branch,
            'day' => $day,
            'isToday' => $day->isSameDay($today),
            'days' => collect(range(6, 0))->map(fn (int $back): CarbonImmutable => $today->subDays($back))->all(),
            'rounds' => collect($tasks)->groupBy(fn (MonitoringTask $task): string => $task->time())->all(),
            'stats' => $this->board->stats($tasks),
            'mineCount' => count(array_filter($tasks, $mine)),
            'mineKeys' => collect($tasks)->filter($mine)->map(fn (MonitoringTask $task): string => $task->point->key.'@'.$task->time())->values()->all(),
            'canRecord' => $user->hasPermission(ClientPermission::MonitoringRecord),
        ]);
    }

    public function show(Request $request, Product $planProduct, string $stage, string $hazard): View
    {
        $user = $this->portal->user();
        $branch = $this->monitoringBranch($this->portal);
        $point = $this->board->point($branch, $planProduct->id, $stage, $hazard) ?? abort(404);
        $month = rescue(fn (): CarbonImmutable => CarbonImmutable::createFromFormat('Y-m', (string) $request->query('month'), MonitoringBoard::timezone())->startOfMonth(), MonitoringBoard::today()->startOfMonth(), report: false);

        $readings = MonitoringReading::query()
            ->where('branch_id', $branch->id)
            ->where('product_id', $planProduct->id)
            ->where('stage_code', $stage)
            ->where('hazard_code', $hazard)
            ->whereBetween('recorded_at', [$month->utc(), $month->endOfMonth()->utc()])
            ->with(['recorder:id,name,name_en', 'releaser:id,name,name_en', 'noter:id,name,name_en', 'employee:id,code,name,name_en', 'branch.client'])
            ->orderByDesc('recorded_at')
            ->get();

        $canRecord = $user->hasPermission(ClientPermission::MonitoringRecord);
        $canManage = $user->hasPermission(ClientPermission::MonitoringManage);

        return view('portal.monitoring.show', [
            'branch' => $branch,
            'point' => $point,
            'month' => $month,
            'months' => collect(range(0, 5))->map(fn (int $back): CarbonImmutable => MonitoringBoard::today()->startOfMonth()->subMonths($back))->all(),
            'readings' => $readings,
            'locked' => $readings->mapWithKeys(fn (MonitoringReading $reading): array => [$reading->id => $this->board->isLocked($reading)])->all(),
            'chart' => $this->chart($readings->sortBy('recorded_at')->values(), $point),
            'officer' => $point->officerId ? $this->board->officers($branch)->firstWhere('id', $point->officerId) : null,
            'canRecord' => $canRecord,
            'canManage' => $canManage,
        ]);
    }

    /**
     * @param  Collection<int, MonitoringTask>  $tasks
     */
    private function todayState(Collection $tasks): ?MonitoringTaskState
    {
        return $tasks->map(fn (MonitoringTask $task): MonitoringTaskState => $task->state)
            ->sortBy(fn (MonitoringTaskState $state): int => self::RANK[$state->value])
            ->first();
    }

    /**
     * @return array{branch: ClientBranch, points: int, stats: array<string, mixed>, holds: int, completion: array<string, mixed>}
     */
    private function branchSnapshot(ClientBranch $branch): array
    {
        return [
            'branch' => $branch,
            'points' => $this->board->points($branch)->count(),
            'stats' => $this->board->stats($this->board->tasks($branch, MonitoringBoard::today())),
            'holds' => MonitoringReading::query()->onHold()->where('branch_id', $branch->id)->count(),
            'completion' => $this->board->completion($branch),
        ];
    }

    /**
     * An SVG line of the numeric readings against the limit line(s), 0–100 box coordinates.
     *
     * @param  Collection<int, MonitoringReading>  $readings
     * @return array{points: list<array{x: float, y: float, ok: bool, label: string}>, lines: list<array{y: float, label: string}>}|null
     */
    private function chart(Collection $readings, MonitoringPointRow $point): ?array
    {
        $numeric = $readings->filter(fn (MonitoringReading $reading): bool => $reading->value !== null)->values();
        $limit = $point->limit;

        if ($numeric->count() < 2) {
            return null;
        }

        $bounds = array_filter([(float) ($limit['v1'] ?? 0) ?: null, isset($limit['v2']) && ($limit['op'] ?? null) === 'range' ? (float) $limit['v2'] : null], fn (?float $value): bool => $value !== null);
        $values = [...$numeric->pluck('value')->all(), ...$bounds];
        $min = min($values);
        $max = max($values);
        $pad = max(1.0, ($max - $min) * 0.15);
        [$min, $max] = [$min - $pad, $max + $pad];
        $y = fn (float $value): float => round(100 - 100 * ($value - $min) / ($max - $min), 2);
        $last = max(1, $numeric->count() - 1);

        return [
            'points' => $numeric->map(fn (MonitoringReading $reading, int $index): array => [
                'x' => round(100 * $index / $last, 2),
                'y' => $y($reading->value),
                'ok' => $reading->within_limit,
                'label' => MonitoringBoard::local($reading->recorded_at)->format('m-d H:i').' · '.$reading->valueText(),
            ])->all(),
            'lines' => array_map(fn (float $bound): array => ['y' => $y($bound), 'label' => rtrim(rtrim(number_format($bound, 2, '.', ''), '0'), '.').' '.($limit['unit'] ?? '')], array_values($bounds)),
        ];
    }
}
