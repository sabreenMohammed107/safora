<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientPermission;
use App\Enums\MonitoringTaskState;
use App\Enums\ProductDisposition;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnMonitoring;
use App\Models\Employee;
use App\Models\MonitoringReading;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\Monitoring\MonitoringPointRow;
use App\Services\Monitoring\MonitoringService;
use App\Services\Monitoring\MonitoringTask;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * «جولة المراقبة» (C2): the quality officer measures the points due now (or one point, or a round's) in
 * one form; the browser judges each value live, a deviation asks for the immediate action and the product
 * decision. Also releasing a held product and correcting a reading (with a reason).
 */
class MonitoringRoundController extends Controller
{
    use WorksOnMonitoring;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly MonitoringBoard $board,
        private readonly MonitoringService $monitoring,
    ) {}

    public function create(Request $request): View
    {
        $branch = $this->monitoringBranch($this->portal);
        $points = $this->board->points($branch);
        $tasks = collect($this->board->tasks($branch, MonitoringBoard::today()));
        $slot = preg_match('/^\d{2}:\d{2}$/', (string) $request->query('slot')) ? (string) $request->query('slot') : null;
        $only = $request->query('point');

        $chosen = match (true) {
            is_string($only) => $points->where('key', $only)->values(),
            $request->boolean('all') => $points,
            $slot !== null => $this->pointsOf($tasks->filter(fn (MonitoringTask $task): bool => $task->time() === $slot && ! $task->state->isDone())),
            default => $this->pointsOf($tasks->filter(fn (MonitoringTask $task): bool => in_array($task->state, [MonitoringTaskState::Due, MonitoringTaskState::Late], true))),
        };

        $showingAll = $chosen->isEmpty() && ! is_string($only);

        return view('portal.monitoring.round', [
            'branch' => $branch,
            'points' => $showingAll ? $points : $chosen,
            'showingAll' => $showingAll || $request->boolean('all'),
            'slot' => $slot,
            'total' => $points->count(),
            'employees' => Employee::query()->where('branch_id', $branch->id)->where('active', true)->orderBy('name')->get(['id', 'code', 'name', 'name_en']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $this->monitoringBranch($this->portal);
        $request->validate([
            'entries' => ['required', 'array', 'max:300'],
            'entries.*' => ['array'],
            'entries.*.value' => ['nullable', 'numeric', 'between:-1000000,1000000'],
            'entries.*.time_value' => ['nullable', 'numeric', 'between:0,1000000'],
            'entries.*.conforms' => ['nullable', 'in:0,1'],
            'entries.*.batch' => ['nullable', 'string', 'max:64'],
            'entries.*.note' => ['nullable', 'string', 'max:1000'],
            'entries.*.employee_id' => ['nullable', 'integer'],
            'entries.*.immediate_action' => ['nullable', 'string', 'max:2000'],
            'entries.*.disposition' => ['nullable', Rule::enum(ProductDisposition::class)],
            'entries.*.quantity' => ['nullable', 'string', 'max:64'],
        ]);

        $readings = $this->monitoring->recordRound($branch, $this->portal->user(), (array) $request->input('entries'));
        $deviations = count(array_filter($readings, fn (MonitoringReading $reading): bool => ! $reading->within_limit));

        return redirect()->route('portal.monitoring.tasks')->with($deviations > 0 ? 'error' : 'status', trans_choice('monitoring.flash.round', count($readings), [
            'count' => count($readings),
            'deviations' => $deviations,
        ]));
    }

    public function release(Request $request, MonitoringReading $monitoringReading): RedirectResponse
    {
        $branch = $this->monitoringBranch($this->portal);
        $this->ensureReadingInBranch($monitoringReading, $branch);
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_map(fn (ProductDisposition $case): string => $case->value, ProductDisposition::releases()))],
            'release_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->monitoring->release($monitoringReading, $this->portal->user(), ProductDisposition::from($data['decision']), $data['release_note'] ?? null);

        return back()->with('status', __('monitoring.flash.released', ['code' => $monitoringReading->code]));
    }

    /**
     * The officer corrects an open day's reading; a locked one only a manager, always with a reason.
     */
    public function correct(Request $request, MonitoringReading $monitoringReading): RedirectResponse
    {
        $user = $this->portal->user();
        $branch = $this->monitoringBranch($this->portal);
        $this->ensureReadingInBranch($monitoringReading, $branch);
        $locked = $this->board->isLocked($monitoringReading);

        abort_unless($locked ? $user->hasPermission(ClientPermission::MonitoringManage) : ($user->hasPermission(ClientPermission::MonitoringRecord) || $user->hasPermission(ClientPermission::MonitoringManage)), 403);

        $data = $request->validate([
            'value' => ['nullable', 'numeric', 'between:-1000000,1000000'],
            'time_value' => ['nullable', 'numeric', 'between:0,1000000'],
            'conforms' => ['nullable', 'in:0,1'],
            'batch' => ['nullable', 'string', 'max:64'],
            'immediate_action' => ['nullable', 'string', 'max:2000'],
            'disposition' => ['nullable', Rule::enum(ProductDisposition::class)],
            'quantity' => ['nullable', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->monitoring->correct($monitoringReading, $user, $data, $data['reason']);

        return back()->with('status', __('monitoring.flash.corrected', ['code' => $monitoringReading->code]));
    }

    /**
     * @param  Collection<int, MonitoringTask>  $tasks
     * @return Collection<int, MonitoringPointRow>
     */
    private function pointsOf($tasks)
    {
        return $tasks->map(fn (MonitoringTask $task): MonitoringPointRow => $task->point)->unique('key')->sortBy('sort')->values();
    }
}
