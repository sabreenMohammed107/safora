<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Http\Requests\Portal\PlanDocumentRequest;
use App\Models\HaccpPlanRef;
use App\Models\Product;
use App\Services\Haccp\BranchPlanDocuments;
use App\Services\Haccp\ProductPlanDocument;
use App\Services\Haccp\ProductPlans;
use App\Services\Haccp\RawMaterialLibrary;
use App\Services\PortalSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * «بيانات الخطة» of a branch product (11_ClientCenter): the same HACCP plan document as the admin's, read
 * by every company user whose plan includes HACCP. The stages, hazards and limits are the branch's plan; the
 * document control, description, raw materials and site tables are SAFORA's until the open branch saves its
 * own copy (haccp_plans.manage). "All branches" is read-only.
 */
class ProductPlanDocumentController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
        private readonly BranchPlanDocuments $documents,
        private readonly ProductPlanDocument $saforaDocuments,
        private readonly RawMaterialLibrary $raw,
    ) {}

    public function show(Product $planProduct): View
    {
        $this->ensurePlanInView($planProduct);

        $branch = $this->portal->currentBranch();
        $inBranch = $branch !== null && $branch->products()->whereKey($planProduct->id)->exists();
        $copy = $inBranch ? $this->documents->copy($branch, $planProduct) : null;

        return view('portal.product-plans.document', [
            'product' => $planProduct,
            'branch' => $branch,
            'copy' => $copy?->loadMissing('editor:id,name,name_en'),
            'outdated' => $copy !== null && $this->documents->isOutdated($copy, $planProduct),
            'plan' => $this->documents->build($planProduct, $inBranch ? $branch : null, $copy),
            'docNo' => $this->plans->documentNumbers(collect([$planProduct]))[$planProduct->code],
            'generalHazards' => $this->saforaDocuments->generalHazards(),
            'library' => $this->raw->materials(),
            'refs' => HaccpPlanRef::query()->whereIn('key', ['method', 'decision', 'monitor', 'deviation'])->pluck('data', 'key'),
            'canEdit' => $inBranch && $this->portal->user()->can('haccp_plans.manage'),
        ]);
    }

    public function update(PlanDocumentRequest $request, Product $planProduct): JsonResponse
    {
        $branch = $this->editableBranch($planProduct);
        $copy = $this->documents->saveForBranch($branch, $planProduct, $request->plan(), $this->portal->user());

        return response()->json([
            'message' => __('product_plans.document.flash.saved', ['name' => $planProduct->name, 'branch' => $branch->name]),
            'plan' => $this->documents->build($planProduct->fresh(), $branch, $copy),
        ]);
    }

    public function destroy(Product $planProduct): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        $this->documents->restoreForBranch($branch, $planProduct, $this->portal->user());

        return redirect()->route('portal.product-plans.document', $planProduct->code)
            ->with('status', __('product_plans.document.flash.restored', ['code' => $planProduct->code, 'branch' => $branch->name]));
    }

    /**
     * The library row of one raw material (to add it to the recipe being edited).
     */
    public function material(Product $planProduct, string $key): JsonResponse
    {
        $this->ensurePlanInView($planProduct);

        return response()->json($this->raw->row($key));
    }

    /**
     * SAFORA's suggested recipe of the product (to restore it while editing).
     */
    public function suggested(Product $planProduct): JsonResponse
    {
        $this->ensurePlanInView($planProduct);

        return response()->json($this->raw->suggested($planProduct->code));
    }
}
