<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Http\Requests\Portal\ProcessStepRequest;
use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Editing the steps of a process flow: add (at the end), edit, move up / down, delete (its hazard
 * analysis rows go with it). Every change clears the flow's on-site verification. A step only opens
 * under its own flow, and only in the flow's branch.
 */
class ProcessStepController extends Controller
{
    use RequiresBranch;

    public function __construct(private readonly PortalSession $portal) {}

    public function store(ProcessStepRequest $request, ProcessFlow $processFlow): RedirectResponse
    {
        $this->ensureEditable($processFlow);

        DB::transaction(function () use ($request, $processFlow): void {
            ProcessFlow::query()->lockForUpdate()->findOrFail($processFlow->id);
            $processFlow->steps()->create([...$request->stepData(), 'sequence' => (int) $processFlow->steps()->max('sequence') + 1]);
            $processFlow->clearVerification();
        });

        return $this->back($processFlow, __('flows.flash.step_added'));
    }

    public function update(ProcessStepRequest $request, ProcessFlow $processFlow, ProcessStep $processStep): RedirectResponse
    {
        $this->ensureEditable($processFlow, $processStep);

        $processStep->update($request->stepData());
        $processFlow->clearVerification();

        return $this->back($processFlow, __('flows.flash.step_saved'));
    }

    public function move(Request $request, ProcessFlow $processFlow, ProcessStep $processStep): RedirectResponse
    {
        $this->ensureEditable($processFlow, $processStep);

        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        DB::transaction(function () use ($processFlow, $processStep, $direction): void {
            $neighbour = $processFlow->steps()
                ->where('sequence', $direction === 'up' ? '<' : '>', $processStep->sequence)
                ->reorder('sequence', $direction === 'up' ? 'desc' : 'asc')
                ->first();

            if ($neighbour === null) {
                return;
            }

            [$from, $to] = [$processStep->sequence, $neighbour->sequence];
            $processStep->update(['sequence' => $to]);
            $neighbour->update(['sequence' => $from]);
            $processFlow->clearVerification();
        });

        return $this->back($processFlow, __('flows.flash.step_moved'));
    }

    public function destroy(ProcessFlow $processFlow, ProcessStep $processStep): RedirectResponse
    {
        $this->ensureEditable($processFlow, $processStep);

        DB::transaction(function () use ($processFlow, $processStep): void {
            $processStep->delete();

            foreach ($processFlow->steps()->get()->values() as $index => $step) {
                $step->update(['sequence' => $index + 1]);
            }

            $processFlow->clearVerification();
        });

        return $this->back($processFlow, __('flows.flash.step_deleted'));
    }

    private function ensureEditable(ProcessFlow $flow, ?ProcessStep $step = null): void
    {
        $branch = $this->requireBranch($this->portal);

        abort_unless((int) $flow->branch_id === (int) $branch->id, 404);
        abort_if($step !== null && (int) $step->process_flow_id !== (int) $flow->id, 404);
    }

    private function back(ProcessFlow $flow, string $message): RedirectResponse
    {
        return redirect()->route('portal.process-flows.show', $flow)->with('status', $message);
    }
}
