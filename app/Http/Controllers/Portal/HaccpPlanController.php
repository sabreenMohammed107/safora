<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\HaccpPlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\HaccpPlan;
use App\Models\HazardAnalysis;
use App\Models\Product;
use App\Services\Haccp\DecisionTree;
use App\Services\Haccp\HaccpPlanBuilder;
use App\Services\Haccp\HazardAnalysisService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The HACCP plan builder of the open branch: one plan per product, built through the 12 Codex steps
 * from the team, product description, flow diagram and hazard analysis; the decision tree and control
 * plans of its CCPs / OPRPs; approval; the printable plan and the one-page infographic. The
 * `haccpPlan` binding is company-scoped; another branch's plan is a 404.
 */
class HaccpPlanController extends Controller
{
    use RequiresBranch;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly HaccpPlanBuilder $builder,
        private readonly HazardAnalysisService $analyses,
    ) {}

    public function index(): View
    {
        $branch = $this->requireBranch($this->portal);

        return view('portal.haccp-plans.index', [
            'branch' => $branch,
            'products' => $branch->products()->with('sector')->orderBy('code')->get(),
            'plans' => HaccpPlan::query()->where('branch_id', $branch->id)->get()->keyBy('product_id'),
        ]);
    }

    /**
     * Opens the product's plan, creating it (and an empty flow) the first time.
     */
    public function store(Request $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);

        $validated = $request->validate([
            'product_id' => ['required', 'integer', Rule::in($branch->products()->pluck('products.id')->all())],
        ]);

        $product = Product::query()->findOrFail($validated['product_id']);
        $this->analyses->flowFor($branch, $product);

        $plan = HaccpPlan::query()->firstOrCreate(
            ['branch_id' => $branch->id, 'product_id' => $product->id],
            ['client_id' => $branch->client_id, 'status' => HaccpPlanStatus::Draft],
        );

        return redirect()->route('portal.haccp-plans.show', $plan);
    }

    public function show(HaccpPlan $haccpPlan): View
    {
        $this->ensureInBranch($haccpPlan);
        $haccpPlan->load(['product.sector', 'approver']);

        $context = $this->builder->context($haccpPlan);
        $steps = $this->builder->steps($context);

        return view('portal.haccp-plans.show', [
            'plan' => $haccpPlan,
            ...$context,
            'steps' => $steps,
            'complete' => $this->builder->isComplete($steps),
            'changedSinceApproval' => $this->builder->changedSinceApproval($haccpPlan, $context),
            'suggestions' => $context['controlRows']->mapWithKeys(fn (HazardAnalysis $row): array => [$row->id => $this->builder->suggestLimits($row, $haccpPlan)]),
            'questions' => DecisionTree::QUESTIONS,
            'tree' => app(DecisionTree::class),
        ]);
    }

    public function print(HaccpPlan $haccpPlan): View
    {
        return $this->document('portal.haccp-plans.print', $haccpPlan);
    }

    /**
     * The one-page visual summary to post on the line: flow with CCPs marked, and each CCP's limit,
     * monitoring and corrective action.
     */
    public function infographic(HaccpPlan $haccpPlan): View
    {
        return $this->document('portal.haccp-plans.infographic', $haccpPlan);
    }

    public function approve(Request $request, HaccpPlan $haccpPlan): RedirectResponse
    {
        $this->ensureInBranch($haccpPlan);

        $validated = $request->validate([
            'approval_note' => ['nullable', 'string', 'max:500'],
            'review_due_on' => ['nullable', 'date', 'after:today'],
        ]);

        if (! $this->builder->isComplete($this->builder->steps($this->builder->context($haccpPlan)))) {
            throw ValidationException::withMessages(['approval_note' => __('haccp_plan.validation.incomplete')]);
        }

        $haccpPlan->update([
            'status' => HaccpPlanStatus::Approved,
            'version' => $haccpPlan->version + 1,
            'approved_by' => $this->portal->user()->id,
            'approved_at' => now(),
            'approval_note' => filled($validated['approval_note'] ?? null) ? trim($validated['approval_note']) : null,
            'review_due_on' => $validated['review_due_on'] ?? now()->addYear()->toDateString(),
        ]);

        return redirect()->route('portal.haccp-plans.show', $haccpPlan)->with('status', __('haccp_plan.flash.approved', ['version' => $haccpPlan->version]));
    }

    private function document(string $view, HaccpPlan $plan): View
    {
        $this->ensureInBranch($plan);
        $plan->load(['product.sector', 'approver', 'branch', 'client']);
        $context = $this->builder->context($plan);

        return view($view, [
            'plan' => $plan,
            ...$context,
            'steps' => $this->builder->steps($context),
            'changedSinceApproval' => $this->builder->changedSinceApproval($plan, $context),
        ]);
    }

    private function ensureInBranch(HaccpPlan $plan): ClientBranch
    {
        $branch = $this->requireBranch($this->portal);
        abort_unless((int) $plan->branch_id === (int) $branch->id, 404);

        return $branch;
    }
}
