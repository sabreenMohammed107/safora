<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\HazardAnalysis;
use App\Models\ProcessFlow;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Services\Haccp\HazardAnalysisService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Process flow diagrams of the open branch's products (Codex steps 4–5): the ordered steps drawn as a
 * diagram with inputs, outputs, rework loops and the hazards found at each step, and the HACCP team's
 * on-site verification. The `processFlow` binding is company-scoped; another branch's flow is a 404.
 */
class ProcessFlowController extends Controller
{
    use RequiresBranch;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly HazardAnalysisService $analyses,
    ) {}

    public function index(): View
    {
        $branch = $this->requireBranch($this->portal);

        return view('portal.process-flows.index', [
            'branch' => $branch,
            'products' => $branch->products()->with('sector')->orderBy('code')->get(),
            'flows' => ProcessFlow::query()->where('branch_id', $branch->id)->withCount('steps')->get()->keyBy('product_id'),
        ]);
    }

    /**
     * Opens the product's flow, creating an empty one the first time.
     */
    public function store(Request $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);

        $validated = $request->validate([
            'product_id' => ['required', 'integer', Rule::in($branch->products()->pluck('products.id')->all())],
        ]);

        $flow = $this->analyses->flowFor($branch, Product::query()->findOrFail($validated['product_id']));

        return redirect()->route('portal.process-flows.show', $flow);
    }

    public function show(ProcessFlow $processFlow): View
    {
        $branch = $this->requireBranch($this->portal);
        $this->ensureInBranch($processFlow, $branch);

        $processFlow->load(['product', 'verifier', 'steps.stepType', 'steps.reworkTo']);

        return view('portal.process-flows.show', [
            'flow' => $processFlow,
            'stepTypes' => ProcessStepType::query()->orderBy('sort_order')->get(),
            'hazardsByStep' => HazardAnalysis::query()
                ->where('process_flow_id', $processFlow->id)
                ->with('hazard')
                ->get()
                ->groupBy(fn (HazardAnalysis $row): string => (string) ($row->process_step_id ?? 'flow')),
        ]);
    }

    /**
     * The HACCP team confirmed on site that the diagram matches what really happens.
     */
    public function verify(Request $request, ProcessFlow $processFlow): RedirectResponse
    {
        $this->ensureInBranch($processFlow, $this->requireBranch($this->portal));

        $validated = $request->validate(['verification_note' => ['nullable', 'string', 'max:500']]);

        if (! $processFlow->steps()->exists()) {
            throw ValidationException::withMessages(['verification_note' => __('flows.validation.no_steps')]);
        }

        $processFlow->verify($this->portal->user(), filled($validated['verification_note'] ?? null) ? trim($validated['verification_note']) : null);

        return redirect()->route('portal.process-flows.show', $processFlow)->with('status', __('flows.flash.verified', ['version' => $processFlow->version]));
    }

    private function ensureInBranch(ProcessFlow $flow, ClientBranch $branch): void
    {
        abort_unless((int) $flow->branch_id === (int) $branch->id, 404);
    }
}
