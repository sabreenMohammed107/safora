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
 * "الحدود الحرجة والحرارة" (docs/html-assets/11_ClientCenter.html, as admin 9_CriticalLimits): every
 * critical limit in the plans of the branch's products, with the conforming value and what counts as a
 * deviation. Changes are made on the product's plan screen (they go to the branch's copy).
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
            'defaults' => ['nullable', 'boolean'],
        ]);

        $branch = $this->portal->currentBranch();
        $products = $this->planProducts();
        $all = $rows->limits($products, $this->plans->plansFor($branch, $products));
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        $visible = array_values(array_filter($all, function (array $row) use ($filters, $search): bool {
            $limit = $row['limit'];
            $text = mb_strtolower(implode(' ', [
                $limit['code'], $row['product']->code, $row['product']->name, PlanSlice::text($row['stage']['name']),
                $row['hazardCode'], $row['hazardName'], PlanSlice::text($limit['label']),
            ]));

            return (blank($filters['sector'] ?? null) || $row['product']->sector?->key === $filters['sector'])
                && (blank($filters['class'] ?? null) || $row['cls'] === $filters['class'])
                && (! ($filters['temperature'] ?? false) || $limit['unit'] === '°C')
                && (! ($filters['defaults'] ?? false) || $limit['def'])
                && ($search === '' || str_contains($text, $search));
        }));

        return view('portal.plan-limits.index', [
            'branch' => $branch,
            'rows' => $visible,
            'total' => count($all),
            'withValue' => count(array_filter($all, fn (array $row): bool => PlanSlice::hasValue($row['limit']))),
            'sectors' => $products->pluck('sector')->filter()->unique('id')->sortBy('name')->values(),
            'filters' => $filters,
        ]);
    }
}
