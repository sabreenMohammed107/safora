<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Http\Requests\Portal\ProductPlanRowRequest;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;

/**
 * The ✏️ dialog of the plan table in the open branch's copy: the hazard and its default limit together.
 */
class ProductPlanRowController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
    ) {}

    public function update(ProductPlanRowRequest $request, Product $planProduct, string $stage, string $hazard): RedirectResponse
    {
        $branch = $this->editableBranch($planProduct);
        abort_if($this->editablePlan($branch, $planProduct)->hazard($stage, $hazard) === null, 404);

        $hazardValues = $request->hazardValues();
        $limitValues = $request->limitValues();

        $this->plans->edit($branch, $planProduct, $this->portal->user(), fn (PlanSlice $plan) => $plan->updateRow($planProduct->code, $stage, $hazard, $hazardValues, $limitValues));

        return $this->backToPlan($planProduct, $branch, 'row-'.$stage.'-'.$hazard);
    }
}
