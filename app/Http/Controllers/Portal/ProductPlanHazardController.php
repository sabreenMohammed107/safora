<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Http\Requests\Portal\ProductPlanHazardRequest;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;

/**
 * Hazards at a stage of the open branch's copy of a product plan. Deleting a hazard deletes its limits.
 */
class ProductPlanHazardController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function store(ProductPlanHazardRequest $request, Product $planProduct, string $stage): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->stage($stage) === null, 404);

        $values = $request->hazardValues();
        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->addHazard($stage, $values));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$stage);
    }

    public function update(ProductPlanHazardRequest $request, Product $planProduct, string $stage, string $hazard): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->hazard($stage, $hazard) === null, 404);

        $values = $request->hazardValues();
        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->updateHazard($stage, $hazard, $values));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$stage);
    }

    public function destroy(Product $planProduct, string $stage, string $hazard): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->hazard($stage, $hazard) === null, 404);

        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->removeHazard($stage, $hazard));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$stage, 'product_plans.flash.deleted');
    }
}
