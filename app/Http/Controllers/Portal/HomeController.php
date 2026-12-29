<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\PlanModule;
use App\Http\Controllers\Controller;
use App\Models\ClientBranch;
use App\Models\HaccpRecord;
use App\Models\Plan;
use App\Services\Employees\EmployeeRegister;
use App\Services\PortalCounts;
use App\Services\PortalSession;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Portal home (11_ClientCenter.html, HOME): welcome and subscription, the sector / product / procedure /
 * record counters, the branch comparison for owners, the food-safety data of the branch products'
 * HACCP plans, and the portal modules with what the plan includes.
 */
class HomeController extends Controller
{
    public function __construct(
        private readonly PortalSession $portal,
        private readonly PortalCounts $counts,
        private readonly EmployeeRegister $register,
    ) {}

    public function __invoke(): View
    {
        $user = $this->portal->user();
        $client = $user->client->load(['subscription.plan.modules', 'subscription.plan.includedPlan.modules', 'category']);
        $subscription = $client->subscription;
        $branches = $this->portal->branches();
        $total = max(1, $subscription->start_date->diffInDays($subscription->end_date));

        return view('portal.home', [
            'client' => $client,
            'subscription' => $subscription,
            'plan' => $subscription->plan,
            'daysLeft' => (int) today()->diffInDays($subscription->end_date, absolute: false),
            'periodPercent' => (int) round(min(100, max(0, $subscription->start_date->diffInDays(today()) / $total * 100))),
            'sectorCount' => $client->allowedSectors()->count(),
            'productCount' => $this->counts->products()->count(),
            'recordCount' => HaccpRecord::query()->where('client_id', $client->id)->whereIn('branch_id', $this->counts->branchIds())->count(),
            'compare' => $user->isOwner() && $branches->count() > 1 ? $this->branchStats($branches) : null,
            'safety' => $user->can('haccp.plans.view') ? $this->counts->safety() : null,
            'modules' => $this->modules($subscription->plan),
            'expiring' => $user->can('employees.view') ? $this->register->upcoming($this->register->summaries($this->register->activeEmployees($client->id, $this->counts->branchIds()), $client)) : null,
            'alertDays' => $this->register->alertDays(),
        ]);
    }

    /**
     * Records today, in the last 7 days and in total, open nonconformities and the last record date, per branch.
     *
     * @param  Collection<int, ClientBranch>  $branches
     * @return Collection<int, array{branch: ClientBranch, today: int, week: int, total: int, open: int, last: ?string}>
     */
    private function branchStats(Collection $branches): Collection
    {
        $stats = HaccpRecord::query()
            ->whereIn('branch_id', $branches->pluck('id'))
            ->toBase()
            ->selectRaw('branch_id, count(*) as total, sum(case when record_date = ? then 1 else 0 end) as today, sum(case when record_date >= ? then 1 else 0 end) as week, sum(case when open_nc then 1 else 0 end) as open_nc, max(record_date) as last_date', [today()->toDateString(), today()->subDays(6)->toDateString()])
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        return $branches->map(fn (ClientBranch $branch): array => [
            'branch' => $branch,
            'today' => (int) ($stats[$branch->id]->today ?? 0),
            'week' => (int) ($stats[$branch->id]->week ?? 0),
            'total' => (int) ($stats[$branch->id]->total ?? 0),
            'open' => (int) ($stats[$branch->id]->open_nc ?? 0),
            'last' => isset($stats[$branch->id]) ? substr((string) $stats[$branch->id]->last_date, 0, 10) : null,
        ]);
    }

    /**
     * The portal modules in the mockup's order, each with whether the plan includes it, else the plan that does.
     *
     * @return list<array{module: PlanModule, included: bool, upgrade: ?string}>
     */
    private function modules(Plan $plan): array
    {
        $order = [PlanModule::Prp, PlanModule::Limits, PlanModule::Sops, PlanModule::Monthly, PlanModule::Forms, PlanModule::Ccp, PlanModule::Haccp, PlanModule::Incidents, PlanModule::Trace, PlanModule::Iso];
        $plans = Plan::query()->with(['modules', 'includedPlan.modules'])->get();

        return array_map(fn (PlanModule $module): array => [
            'module' => $module,
            'included' => $plan->hasModule($module),
            'upgrade' => $plans->first(fn (Plan $candidate): bool => $candidate->hasModule($module))?->name,
        ], $order);
    }
}
