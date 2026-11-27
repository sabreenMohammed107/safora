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
 * "المخاطر" (docs/html-assets/11_ClientCenter.html, as admin 15_GeneralHazards): one card per general
 * hazard in the plans of the branch's products — products and stages, S and L ranges, the highest S×L,
 * the class split, and the stages with the highest score.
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
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        $visible = array_values(array_filter($cards, function (array $card) use ($filters, $search): bool {
            $group = $card['hazard']?->group?->value ?? self::MIXED;
            $text = mb_strtolower($card['code'].' '.implode(' ', array_values($card['hazard']?->getTranslations('name') ?? [])));

            return (blank($filters['group'] ?? null) || $group === $filters['group']) && ($search === '' || str_contains($text, $search));
        }));

        return view('portal.plan-hazards.index', [
            'branch' => $branch,
            'cards' => $visible,
            'total' => count($cards),
            'productCount' => $products->count(),
            'filters' => $filters,
            'groups' => collect($cards)->map(fn (array $card): ?HazardGroup => $card['hazard']?->group)->unique()->values(),
        ]);
    }
}
