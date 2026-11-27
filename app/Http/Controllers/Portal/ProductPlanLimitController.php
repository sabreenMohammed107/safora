<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Http\Requests\Portal\ProductPlanLimitRequest;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;

/**
 * Critical limits of a hazard in the open branch's copy of a product plan. A new limit joins the
 * hazard's card as another alternative; one option per card is the default.
 */
class ProductPlanLimitController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function store(ProductPlanLimitRequest $request, Product $planProduct, string $stage, string $hazard): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->hazard($stage, $hazard) === null, 404);

        $values = $request->limitValues();
        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan): string => $plan->addLimit($planProduct->code, $stage, $hazard, $values));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$stage);
    }

    public function update(ProductPlanLimitRequest $request, Product $planProduct, string $limit): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        $current = $this->editablePlan($branch, $planProduct)->limit($limit) ?? abort(404);

        $values = $request->limitValues();
        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->updateLimit($limit, $values));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$current['stage']);
    }

    public function destroy(Product $planProduct, string $limit): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        $current = $this->editablePlan($branch, $planProduct)->limit($limit) ?? abort(404);

        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->removeLimit($limit));

        return $this->backToPlan($planProduct, $branch, 'stage-'.$current['stage'], 'product_plans.flash.deleted');
    }
}
