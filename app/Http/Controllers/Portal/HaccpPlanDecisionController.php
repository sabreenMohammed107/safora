<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\EnsuresPlanRow;
use App\Models\HaccpPlan;
use App\Models\HazardAnalysis;
use App\Services\Haccp\DecisionTree;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Step 7: the decision tree for one hazard of the plan. The answers are kept with the hazard, and the
 * tree's outcome becomes its decision (no outcome yet clears it).
 */
class HaccpPlanDecisionController extends Controller
{
    use EnsuresPlanRow;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly DecisionTree $tree,
    ) {}

    public function update(Request $request, HaccpPlan $haccpPlan, HazardAnalysis $hazardAnalysis): RedirectResponse
    {
        $this->ensurePlanRow($this->portal, $haccpPlan, $hazardAnalysis);

        $answers = $request->validate(collect(DecisionTree::QUESTIONS)
            ->mapWithKeys(fn (string $question): array => [$question => ['nullable', Rule::in(['yes', 'no'])]])
            ->all());

        $result = $this->tree->decide($hazardAnalysis->score, $answers);

        $hazardAnalysis->update([
            'decision_answers' => array_filter($answers),
            'decision' => $result['decision'],
            'updated_by' => $this->portal->user()->id,
        ]);

        return redirect()->to(route('portal.haccp-plans.show', $haccpPlan).'#decisions')
            ->with('status', __('haccp_plan.decision.flash', ['code' => $hazardAnalysis->hazard->code, 'result' => __('haccp_plan.decision.reasons.'.$result['reason'])]));
    }
}
