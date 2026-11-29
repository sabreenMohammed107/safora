<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Services\Haccp\BranchPlanRows;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "الحدود الحرجة والحرارة" (docs/html-assets/11_ClientCenter.html, limits): the critical limits in the
 * plans of the branch's products, grouped by product, with a sector panel and CCP / OPRP / temperature
 * filters. Limits without a numeric value ("المراحل بلا رقم") are listed on their own. Changes are made
 * on the product's plan screen (they go to the branch's copy).
 */
class PlanLimitController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function index(Request $request, BranchPlanRows $rows): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:64'],
            'class' => ['nullable', Rule::in(['CCP', 'OPRP', 'PRP'])],
            'temperature' => ['nullable', 'boolean'],
            'blank' => ['nullable', 'boolean'],
        ]);

        $branch = $this->portal->currentBranch();
        $products = $this->planProducts();
        $all = $rows->limits($products, $this->plans->plansFor($branch, $products));
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $blank = (bool) ($filters['blank'] ?? false);
        $isTemperature = fn (array $row): bool => $row['limit']['unit'] === '°C';

        $visible = array_values(array_filter($all, function (array $row) use ($filters, $search, $blank, $isTemperature): bool {
            $limit = $row['limit'];
            $text = mb_strtolower(implode(' ', [
                $limit['code'], $row['product']->code, $row['product']->name, PlanSlice::text($row['stage']['name']),
                $row['hazardCode'], $row['hazardName'], PlanSlice::text($limit['label']),
            ]));

            return (blank($filters['sector'] ?? null) || $row['product']->sector?->key === $filters['sector'])
                && (blank($filters['class'] ?? null) || $row['cls'] === $filters['class'])
                && (! ($filters['temperature'] ?? false) || $isTemperature($row))
                && PlanSlice::hasValue($limit) !== $blank
                && ($search === '' || str_contains($text, $search));
        }));

        $withValue = array_filter($all, fn (array $row): bool => PlanSlice::hasValue($row['limit']));
        $sectors = collect($withValue)->groupBy(fn (array $row): string => (string) $row['product']->sector?->key)
            ->map(fn ($group, string $key): array => [
                'key' => $key,
                'name' => (string) $group->first()['product']->sector?->name,
                'count' => $group->count(),
                'temperature' => $group->filter($isTemperature)->count(),
            ])
            ->filter(fn (array $sector): bool => $sector['key'] !== '')
            ->sortBy('name')->values();

        return view('portal.plan-limits.index', [
            'branch' => $branch,
            'productCount' => $products->count(),
            'groups' => collect($visible)->groupBy(fn (array $row): string => $row['product']->code),
            'stats' => [
                'shown' => count($visible),
                'ccp' => count(array_filter($visible, fn (array $row): bool => $row['cls'] === 'CCP')),
                'temperature' => count(array_filter($visible, $isTemperature)),
            ],
            'sectors' => $sectors,
            'sectorTotal' => ['count' => count($withValue), 'temperature' => count(array_filter($withValue, $isTemperature))],
            'blankCount' => count($all) - count($withValue),
            'canEdit' => $branch !== null && $this->portal->user()->can('haccp_plans.manage'),
            'filters' => $filters,
        ]);
    }
}
