<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\EnsuresPlanRow;
use App\Http\Requests\Portal\HaccpPlanControlRequest;
use App\Models\HaccpPlan;
use App\Models\HaccpPlanControl;
use App\Models\HazardAnalysis;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;

/**
 * Steps 8–12: the control plan of one CCP / OPRP hazard of the plan (created on first save).
 */
class HaccpPlanControlController extends Controller
{
    use EnsuresPlanRow;

    public function __construct(private readonly PortalSession $portal) {}

    public function update(HaccpPlanControlRequest $request, HaccpPlan $haccpPlan, HazardAnalysis $hazardAnalysis): RedirectResponse
    {
        $this->ensurePlanRow($this->portal, $haccpPlan, $hazardAnalysis);
        abort_unless($hazardAnalysis->needsControl(), 404);

        HaccpPlanControl::query()->updateOrCreate(
            ['hazard_analysis_id' => $hazardAnalysis->id],
            [...$request->controlData(), 'haccp_plan_id' => $haccpPlan->id],
        );

        return redirect()->to(route('portal.haccp-plans.show', $haccpPlan).'#control-'.$hazardAnalysis->id)
            ->with('status', __('haccp_plan.flash.control_saved', ['code' => $hazardAnalysis->hazard->code]));
    }
}
