<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Http\Requests\Portal\CcpReadingRequest;
use App\Models\CcpReading;
use App\Models\HaccpPlan;
use App\Models\HaccpPlanControl;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Monitoring readings of a CCP / OPRP. A value is checked against the linked library limit when that
 * limit can be checked automatically; a reading outside the limit needs the corrective action taken.
 */
class CcpReadingController extends Controller
{
    use RequiresBranch;

    public function __construct(private readonly PortalSession $portal) {}

    public function store(CcpReadingRequest $request, HaccpPlan $haccpPlan, HaccpPlanControl $haccpPlanControl): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        abort_unless((int) $haccpPlan->branch_id === (int) $branch->id && (int) $haccpPlanControl->haccp_plan_id === (int) $haccpPlan->id, 404);

        $value = $request->filled('value') ? (float) $request->input('value') : null;
        $withinLimit = $value !== null ? $haccpPlanControl->criticalLimit?->conforms($value) : null;
        $correctiveAction = $request->filled('corrective_action') ? trim($request->string('corrective_action')->value()) : null;

        if ($withinLimit === false && $correctiveAction === null) {
            throw ValidationException::withMessages(['corrective_action' => __('haccp_plan.validation.corrective_required')]);
        }

        CcpReading::create([
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'haccp_plan_control_id' => $haccpPlanControl->id,
            'value' => $value,
            'observation' => $request->filled('observation') ? trim($request->string('observation')->value()) : null,
            'within_limit' => $withinLimit,
            'corrective_action' => $correctiveAction,
            'recorded_at' => $request->filled('recorded_at') ? $request->date('recorded_at') : now(),
            'recorded_by' => $this->portal->user()->id,
        ]);

        return redirect()->to(route('portal.haccp-plans.show', $haccpPlan).'#control-'.$haccpPlanControl->hazard_analysis_id)
            ->with('status', __($withinLimit === false ? 'haccp_plan.flash.reading_deviation' : 'haccp_plan.flash.reading_saved'));
    }
}
