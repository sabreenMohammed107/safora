<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Services\Haccp\BranchPlanRows;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\View\View;

class HomeController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function __invoke(BranchPlanRows $rows): View
    {
        $client = $this->portal->user()->client->load(['subscription.plan.modules', 'subscription.plan.includedPlan.modules', 'category']);
        $subscription = $client->subscription;

        return view('portal.home', [
            'client' => $client,
            'subscription' => $subscription,
            'plan' => $subscription->plan,
            'daysLeft' => (int) today()->diffInDays($subscription->end_date, absolute: false),
            'branches' => $this->portal->branches()->loadCount('users'),
            'safety' => $this->portal->user()->can('haccp.plans.view') ? $this->safetyStats($rows) : null,
        ]);
    }

    /**
     * "بيانات سلامة الغذاء" (11_ClientCenter portalStats): limits, temperature limits, CCPs and OPRPs
     * in the plans of the products in view, and the limits per sector.
     *
     * @return array{limits: int, temperature: int, ccp: int, oprp: int, sectors: list<array{name: string, count: int}>}
     */
    private function safetyStats(BranchPlanRows $rows): array
    {
        $products = $this->planProducts();
        $plans = $this->plans->plansFor($this->portal->currentBranch(), $products);
        $limits = collect($rows->limits($products, $plans));
        $points = collect($rows->controlPoints($products, $plans));

        return [
            'limits' => $limits->count(),
            'temperature' => $limits->filter(fn (array $row): bool => $row['limit']['unit'] === '°C')->count(),
            'ccp' => $points->where('cls', 'CCP')->count(),
            'oprp' => $points->where('cls', 'OPRP')->count(),
            'sectors' => $limits->groupBy(fn (array $row): string => (string) $row['product']->sector?->name)
                ->map(fn ($group, string $name): array => ['name' => $name, 'count' => $group->count()])
                ->filter(fn (array $sector): bool => $sector['name'] !== '')
                ->values()->all(),
        ];
    }
}
