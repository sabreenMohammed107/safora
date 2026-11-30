<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Http\Requests\Portal\ProductPlanStageRequest;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Stages of the open branch's copy of a product plan: add (after a stage), rename, move, delete.
 * The first change copies the SAFORA plan into the branch.
 */
class ProductPlanStageController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function store(ProductPlanStageRequest $request, Product $planProduct): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        $after = $request->filled('after') ? $request->string('after')->value() : null;

        $code = $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan): string => $plan->addStage(
            $planProduct->code, $request->name(), $request->boolean('is_conditional'), $after !== null && $plan->stage($after) !== null ? $after : null,
        ));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$code);
    }

    /**
     * Renames a stage or flags it conditional. The plan page saves it over AJAX (JSON); a plain form post redirects.
     */
    public function update(ProductPlanStageRequest $request, Product $planProduct, string $stage): RedirectResponse|JsonResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->stage($stage) === null, 404);

        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->updateStage($stage, $request->name(), $request->boolean('is_conditional')));

        if ($request->expectsJson()) {
            return response()->json(['message' => __('product_plans.flash.saved', ['branch' => $branch->name, 'code' => $planProduct->code])]);
        }

        return $this->backToPlan($planProduct, $branch, 'stage-'.$stage);
    }

    public function move(Request $request, Product $planProduct, string $stage): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->stage($stage) === null, 404);

        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->moveStage($stage, $direction === 'up' ? -1 : 1));

        return redirect()->to(route('portal.product-plans.show', $planProduct->code).'#stage-'.$stage);
    }

    public function destroy(Product $planProduct, string $stage): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->stage($stage) === null, 404);

        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->removeStage($stage));

        return $this->backToPlan($planProduct, $branch, 'stages', 'product_plans.flash.deleted');
    }
}
