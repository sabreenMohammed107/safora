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
 * "نقاط التحكم (CCP / OPRP)" (docs/html-assets/11_ClientCenter.html): every CCP and OPRP hazard in the
 * plans of the branch's products, with its stage and default critical limit.
 */
class PlanControlPointController extends Controller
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
            'class' => ['nullable', Rule::in(['CCP', 'OPRP'])],
        ]);

        $branch = $this->portal->currentBranch();
        $products = $this->planProducts();
        $all = $rows->controlPoints($products, $this->plans->plansFor($branch, $products));
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        $visible = array_values(array_filter($all, function (array $row) use ($filters, $search): bool {
            $text = mb_strtolower(implode(' ', [$row['number'], $row['product']->code, $row['product']->name, PlanSlice::text($row['stage']['name']), $row['hazard']['hazard'], $row['hazardName']]));

            return (blank($filters['sector'] ?? null) || $row['product']->sector?->key === $filters['sector'])
                && (blank($filters['class'] ?? null) || $row['cls'] === $filters['class'])
                && ($search === '' || str_contains($text, $search));
        }));

        return view('portal.plan-controls.index', [
            'branch' => $branch,
            'rows' => $visible,
            'counts' => ['CCP' => count(array_filter($all, fn (array $row): bool => $row['cls'] === 'CCP')), 'OPRP' => count(array_filter($all, fn (array $row): bool => $row['cls'] === 'OPRP'))],
            'sectors' => $products->pluck('sector')->filter()->unique('id')->sortBy('name')->values(),
            'filters' => $filters,
        ]);
    }
}
