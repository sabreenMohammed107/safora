<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Http\Requests\Portal\HazardAnalysisPrefillRequest;
use App\Http\Requests\Portal\HazardAnalysisRequest;
use App\Http\Requests\Portal\HazardAnalysisRowRequest;
use App\Models\ClientBranch;
use App\Models\Hazard;
use App\Models\HazardAnalysis;
use App\Models\ProcessFlow;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Services\Haccp\HazardAnalysisService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The open branch's hazard analysis: per product, a process flow built from standard step types, and a
 * checklist pre-filled from the hazard library that the HACCP team rates (S × L) and classifies.
 * Route bindings are company-scoped; every action also requires the row to belong to the open branch,
 * so another branch's analysis is a 404 just like another company's.
 */
class HazardAnalysisController extends Controller
{
    use RequiresBranch;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly HazardAnalysisService $analyses,
    ) {}

    public function index(): View
    {
        $branch = $this->requireBranch($this->portal);

        return view('portal.hazard-analysis.index', [
            'branch' => $branch,
            'products' => $branch->products()->with('sector')->orderBy('code')->get(),
            'flows' => ProcessFlow::query()
                ->where('branch_id', $branch->id)
                ->with(['product', 'steps', 'analyses' => fn ($query) => $query->with('hazard')->orderBy('process_step_id')->orderBy('id')])
                ->orderBy('id')
                ->get(),
            'stepTypes' => ProcessStepType::query()->orderBy('sort_order')->get(),
            'hazards' => Hazard::query()->orderBy('code')->get(),
        ]);
    }

    public function prefill(HazardAnalysisPrefillRequest $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $product = Product::query()->findOrFail($request->integer('product_id'));

        $flow = $this->analyses->flowFor($branch, $product, $request->stepTypeIds());
        $created = $this->analyses->prefillForBranchProduct($branch, $product, $flow, $this->portal->user());

        return redirect()->route('portal.hazard-analysis.index')
            ->with('status', trans_choice('hazards.portal.flash.prefilled', $created, ['count' => $created, 'product' => $product->name]));
    }

    public function store(HazardAnalysisRowRequest $request, ProcessFlow $processFlow): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $this->ensureInBranch($processFlow, $branch);

        $hazard = Hazard::query()->findOrFail($request->integer('hazard_id'));

        HazardAnalysis::create([
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'process_flow_id' => $processFlow->id,
            'process_step_id' => $request->filled('process_step_id') ? $request->integer('process_step_id') : null,
            'hazard_id' => $hazard->id,
            'severity' => $hazard->typical_severity,
            'created_by' => $this->portal->user()->id,
            'updated_by' => $this->portal->user()->id,
        ]);

        return redirect()->route('portal.hazard-analysis.index')->with('status', __('hazards.portal.flash.added', ['code' => $hazard->code]));
    }

    public function update(HazardAnalysisRequest $request, HazardAnalysis $hazardAnalysis): RedirectResponse
    {
        $this->ensureInBranch($hazardAnalysis, $this->requireBranch($this->portal));

        $hazardAnalysis->update([...$request->assessment(), 'updated_by' => $this->portal->user()->id]);

        return redirect()->route('portal.hazard-analysis.index')->with('status', __('hazards.portal.flash.saved', ['code' => $hazardAnalysis->hazard->code]));
    }

    public function destroy(HazardAnalysis $hazardAnalysis): RedirectResponse
    {
        $this->ensureInBranch($hazardAnalysis, $this->requireBranch($this->portal));

        $hazardAnalysis->delete();

        return redirect()->route('portal.hazard-analysis.index')->with('status', __('hazards.portal.flash.deleted', ['code' => $hazardAnalysis->hazard->code]));
    }

    private function ensureInBranch(ProcessFlow|HazardAnalysis $row, ClientBranch $branch): void
    {
        abort_unless((int) $row->branch_id === (int) $branch->id, 404);
    }
}
