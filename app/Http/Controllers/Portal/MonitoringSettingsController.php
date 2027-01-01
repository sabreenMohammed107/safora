<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\MonitoringApproval as ApprovalMode;
use App\Enums\MonitoringFrequency;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnMonitoring;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\Monitoring\MonitoringService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * «إعداد المراقبة» (C4, monitoring.manage): the branch's round times, grace minutes and default quality
 * officer, and each control point's frequency, officer and place on the round. The owner also chooses the
 * company's sign-off (none, daily, weekly).
 */
class MonitoringSettingsController extends Controller
{
    use WorksOnMonitoring;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly MonitoringBoard $board,
        private readonly MonitoringService $monitoring,
    ) {}

    public function edit(): View
    {
        $branch = $this->monitoringBranch($this->portal);

        return view('portal.monitoring.settings', [
            'branch' => $branch,
            'points' => $this->board->points($branch, withInactive: true),
            'officers' => $this->board->officers($branch),
            'rounds' => $this->board->rounds($branch),
            'lateMinutes' => $this->board->lateMinutes($branch),
            'defaults' => $this->board->defaults(),
            'mode' => $this->board->approvalMode($branch->client),
            'approvalDay' => $this->board->approvalDay($branch->client),
            'isOwner' => $this->portal->user()->isOwner(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $branch = $this->monitoringBranch($this->portal);
        $data = $request->validate([
            'rounds' => ['required', 'array', 'min:1', 'max:12'],
            'rounds.*' => ['nullable', 'date_format:H:i'],
            'late_minutes' => ['required', 'integer', 'between:5,240'],
            'officer_id' => ['nullable', 'integer'],
            'points' => ['nullable', 'array', 'max:500'],
            'points.*.active' => ['nullable', 'boolean'],
            'points.*.frequency' => ['nullable', Rule::enum(MonitoringFrequency::class)],
            'points.*.hours' => ['nullable', 'integer', 'between:1,12'],
            'points.*.weekday' => ['nullable', 'integer', 'between:0,6'],
            'points.*.officer_id' => ['nullable', 'integer'],
            'points.*.location' => ['nullable', 'string', 'max:100'],
            'points.*.sort' => ['nullable', 'integer', 'between:0,999'],
        ], attributes: ['rounds.*' => __('monitoring.settings.round_time')]);

        $rounds = array_values(array_filter((array) $data['rounds']));

        if ($rounds === []) {
            throw ValidationException::withMessages(['rounds' => __('monitoring.errors.rounds')]);
        }

        $this->monitoring->saveBranchSettings(
            $branch,
            $rounds,
            (int) $data['late_minutes'],
            isset($data['officer_id']) ? (int) $data['officer_id'] : null,
            (array) ($data['points'] ?? []),
        );

        return redirect()->route('portal.monitoring.settings')->with('status', __('monitoring.flash.settings_saved', ['branch' => $branch->name]));
    }

    public function updateCompany(Request $request): RedirectResponse
    {
        $user = $this->portal->user();
        abort_unless($user->isOwner(), 403);

        $data = $request->validate([
            'approval' => ['required', Rule::enum(ApprovalMode::class)],
            'approval_day' => ['nullable', 'integer', 'between:0,6'],
        ]);

        $this->monitoring->saveCompanySettings($user->client, ApprovalMode::from($data['approval']), isset($data['approval_day']) ? (int) $data['approval_day'] : null);

        return redirect()->route('portal.monitoring.settings')->with('status', __('monitoring.flash.company_saved'));
    }
}
