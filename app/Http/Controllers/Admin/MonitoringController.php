<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ClientStatus;
use App\Enums\MonitoringApproval as ApprovalMode;
use App\Enums\PlanModule;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Setting;
use App\Services\Monitoring\MonitoringBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * HACCP center «متابعة المراقبة»: which active clients record their daily monitoring and which stopped
 * (completion over the last 7 days, deviations, holds, the last reading), and SAFORA's default setup for
 * clients and branches that have not chosen their own.
 */
class MonitoringController extends Controller
{
    /** No reading for this many days counts as "stopped". */
    public const int STOPPED_DAYS = 3;

    public function index(Request $request, MonitoringBoard $board): View
    {
        $filter = in_array($request->query('filter'), ['risk', 'never'], true) ? $request->query('filter') : 'all';
        $today = MonitoringBoard::today();

        $rows = Client::query()
            ->where('status', ClientStatus::Active)
            ->with(['subscription.plan.modules', 'subscription.plan.includedPlan.modules'])
            ->orderBy('code')
            ->get()
            ->filter(fn (Client $client): bool => (bool) $client->subscription?->plan?->hasModule(PlanModule::Ccp))
            ->map(function (Client $client) use ($board, $today): array {
                $overview = $board->overview($client);
                $daysAgo = $overview['last'] ? (int) $overview['last']->startOfDay()->diffInDays($today) : null;

                return [
                    'client' => $client,
                    'overview' => $overview,
                    'days_ago' => $daysAgo,
                    'never' => $overview['points'] > 0 && $overview['last'] === null,
                    'risk' => $overview['points'] > 0 && ($daysAgo === null || $daysAgo >= self::STOPPED_DAYS || ($overview['percent'] ?? 100) < 60 || $overview['holds'] > 0),
                ];
            })
            ->values();

        return view('admin.haccp.monitoring.index', [
            'rows' => $filter === 'all' ? $rows : $rows->where($filter, true)->values(),
            'counts' => ['all' => $rows->count(), 'risk' => $rows->where('risk', true)->count(), 'never' => $rows->where('never', true)->count()],
            'stopped' => $rows->filter(fn (array $row): bool => $row['days_ago'] !== null && $row['days_ago'] >= self::STOPPED_DAYS)->count(),
            'filter' => $filter,
            'defaults' => $board->defaults(),
            'canEditDefaults' => $request->user()->can('haccp.manage'),
        ]);
    }

    public function defaults(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'approval' => ['required', Rule::enum(ApprovalMode::class)],
            'rounds' => ['required', 'string', 'max:200'],
            'late_minutes' => ['required', 'integer', 'between:5,240'],
        ], attributes: [
            'approval' => __('monitoring.admin.default_approval'),
            'rounds' => __('monitoring.admin.default_rounds'),
            'late_minutes' => __('monitoring.admin.default_late'),
        ]);
        $rounds = MonitoringBoard::cleanRounds(preg_split('/[\s,،]+/u', $data['rounds']) ?: []);

        if ($rounds === []) {
            throw ValidationException::withMessages(['rounds' => __('monitoring.errors.rounds')]);
        }

        Setting::write(MonitoringBoard::SETTING_KEY, [
            'approval' => $data['approval'],
            'rounds' => $rounds,
            'late_minutes' => (int) $data['late_minutes'],
        ]);

        return redirect()->route('admin.haccp.monitoring.index')->with('status', __('monitoring.admin.saved'));
    }
}
