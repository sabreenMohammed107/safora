<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\MonitoringApproval as ApprovalMode;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnMonitoring;
use App\Models\MonitoringApproval;
use App\Models\MonitoringReading;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\Monitoring\MonitoringService;
use App\Services\PortalSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «متابعة المراقبة» (C11, monitoring.manage): the deviations log with the officer's decisions (the
 * manager may add a note, never change the decision), and, when the company chose a sign-off, the
 * periods waiting for it.
 */
class MonitoringReviewController extends Controller
{
    use WorksOnMonitoring;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly MonitoringBoard $board,
        private readonly MonitoringService $monitoring,
    ) {}

    public function index(Request $request): View
    {
        $branch = $this->monitoringBranch($this->portal);
        $mode = $this->board->approvalMode($branch->client);
        $tab = $request->query('tab') === 'approval' && $mode !== ApprovalMode::None ? 'approval' : 'deviations';

        return view('portal.monitoring.review', [
            'branch' => $branch,
            'tab' => $tab,
            'mode' => $mode,
            'deviations' => MonitoringReading::query()->deviations()
                ->where('branch_id', $branch->id)
                ->where('recorded_at', '>=', now()->subDays(30))
                ->with(['product', 'recorder:id,name,name_en', 'releaser:id,name,name_en', 'noter:id,name,name_en'])
                ->orderByDesc('recorded_at')
                ->get(),
            'pending' => collect($this->board->pendingPeriods($branch))->map(fn (array $period): array => [
                ...$period,
                'summary' => $this->board->periodSummary($branch, $period['starts'], $period['ends']),
            ])->all(),
            'approved' => MonitoringApproval::query()->where('branch_id', $branch->id)->with('approver:id,name,name_en')->orderByDesc('ends_on')->limit(10)->get(),
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $branch = $this->monitoringBranch($this->portal);
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $tz = MonitoringBoard::timezone();

        $this->monitoring->approve(
            $branch,
            $this->portal->user(),
            CarbonImmutable::createFromFormat('Y-m-d', $data['starts_on'], $tz)->startOfDay(),
            CarbonImmutable::createFromFormat('Y-m-d', $data['ends_on'], $tz)->startOfDay(),
            $data['note'] ?? null,
        );

        return redirect()->route('portal.monitoring.review', ['tab' => 'approval'])->with('status', __('monitoring.flash.approved'));
    }

    public function note(Request $request, MonitoringReading $monitoringReading): RedirectResponse
    {
        $branch = $this->monitoringBranch($this->portal);
        $this->ensureReadingInBranch($monitoringReading, $branch);
        $data = $request->validate(['manager_note' => ['required', 'string', 'max:1000']]);

        $this->monitoring->note($monitoringReading, $this->portal->user(), $data['manager_note']);

        return back()->with('status', __('monitoring.flash.noted'));
    }
}
