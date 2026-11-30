<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\HazardGroup;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Services\Haccp\BranchPlanRows;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "المخاطر" (docs/html-assets/11_ClientCenter.html, hazards): one card per general hazard in the plans of
 * the branch's products — its Saudi-registry hazards, products and stages, S and L ranges, the highest
 * S×L, the class split, the riskiest stages and every linked product. Search and type filter run in the
 * browser; ?q= and ?group= only set their starting values.
 */
class PlanHazardController extends Controller
{
    use WorksOnProductPlans;

    /** Filter value for general hazards with no single group (mixed). */
    public const string MIXED = 'mixed';

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function index(Request $request, BranchPlanRows $rows): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', Rule::in([...array_column(HazardGroup::cases(), 'value'), self::MIXED])],
        ]);

        $branch = $this->portal->currentBranch();
        $products = $this->planProducts();
        $cards = $rows->hazardCards($products, $this->plans->plansFor($branch, $products));

        return view('portal.plan-hazards.index', [
            'branch' => $branch,
            'cards' => $cards,
            'productCount' => $products->count(),
            'filters' => $filters,
            'groups' => collect($cards)->map(fn (array $card): ?HazardGroup => $card['hazard']?->group)->unique()->values(),
        ]);
    }
}
