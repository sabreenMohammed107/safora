<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Models\BranchProductPlan;
use App\Models\Product;
use App\Services\Haccp\BranchPlanRows;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\Haccp\RiskClassifier;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The HACCP plan of each product the branch makes (docs/html-assets/11_ClientCenter.html, "خطط الهاسب"):
 * one card per branch product, and the plan screen (product data, plan table, flow diagram, stages with
 * their hazards and critical limits). A branch sees the SAFORA plan until its first edit copies it;
 * "restore" drops the copy. In "all branches" mode the SAFORA plans are shown read-only.
 */
class ProductPlanController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:64'],
        ]);

        $branch = $this->portal->currentBranch();
        $products = $this->planProducts();
        $copies = $branch ? $this->plans->copies([$branch->id])->get($branch->id, collect()) : collect();
        $plans = $this->plans->plansFor($branch, $products, $copies);
        $documents = $this->plans->documentNumbers($products);
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        $visible = $products
            ->filter(fn (Product $product): bool => blank($filters['sector'] ?? null) || $product->sector?->key === $filters['sector'])
            ->filter(fn (Product $product): bool => $search === '' || str_contains(
                mb_strtolower(implode(' ', [$product->code, $documents[$product->code], ...array_values($product->getTranslations('name'))])),
                $search,
            ))
            ->values();

        return view('portal.product-plans.index', [
            'branch' => $branch,
            'products' => $visible,
            'total' => $products->count(),
            'plans' => $plans,
            'copies' => $copies,
            'outdated' => $copies->map(fn (BranchProductPlan $copy): bool => $this->plans->isOutdated($copy)),
            'documents' => $documents,
            'sectors' => $products->pluck('sector')->filter()->unique('id')->sortBy('name')->values(),
            'filters' => $filters,
        ]);
    }

    public function show(Product $planProduct, RiskClassifier $classifier, BranchPlanRows $rows): View
    {
        $this->ensurePlanInView($planProduct);
        $planProduct->loadMissing(['sector', 'storageType']);

        $branch = $this->portal->currentBranch();
        $inBranch = $branch !== null && $branch->products()->whereKey($planProduct->id)->exists();
        $copy = $branch ? $this->plans->copy($branch, $planProduct) : null;

        return view('portal.product-plans.show', [
            'product' => $planProduct,
            'branch' => $branch,
            'plan' => $this->plans->plan($branch, $planProduct, $copy),
            'copy' => $copy?->loadMissing('editor:id,name,name_en'),
            'outdated' => $copy !== null && $this->plans->isOutdated($copy),
            'canEdit' => $inBranch && $this->portal->user()->can('haccp_plans.manage'),
            'document' => $this->plans->documentNumbers(collect([$planProduct]))[$planProduct->code],
            'generalHazards' => $this->plans->generalHazards()->where('active', true)->values(),
            'hazardName' => $rows->hazardName(...),
            'riskClasses' => ['map' => $classifier->map(), 'options' => $classifier->options()],
        ]);
    }

    /**
     * Drops the open branch's copy: the branch follows the SAFORA plan again. Filled records are kept.
     */
    public function destroy(Product $planProduct): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        $this->plans->restore($branch, $planProduct, $this->portal->user());

        return $this->backToPlan($planProduct, $branch, 'plan-top', 'product_plans.flash.restored');
    }

    /**
     * A stage's display name, for the Blade views.
     *
     * @param  array{name: array<string, string>, code: string}  $stage
     */
    public static function stageName(array $stage): string
    {
        return PlanSlice::text($stage['name']) ?: $stage['code'];
    }
}
