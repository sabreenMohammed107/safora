<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\HaccpForm;
use App\Models\HaccpRecord;
use App\Services\Forms\RecordGrid;
use App\Services\Forms\RecordValidator;
use App\Services\PortalSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Records of one form in the open branch (Sprint 7): add (optionally from the last record), edit,
 * delete. Values are validated against the form's record fields; empty required fields keep the record
 * "incomplete" (draft). Route permissions: records.create / records.edit / records.delete.
 *
 * The workspace grid (one row saved with Enter) sends the same requests as JSON and gets the saved row
 * back; validation errors come back as the usual 422 JSON keyed `data.<field>`.
 */
class FormRecordController extends Controller
{
    use RequiresBranch;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly RecordValidator $validator,
        private readonly RecordGrid $grid,
    ) {}

    public function create(Request $request, HaccpForm $prpForm): View
    {
        $branch = $this->requireBranch($this->portal);
        $values = [];

        if ($request->boolean('copy')) {
            $last = HaccpRecord::query()->where('branch_id', $branch->id)->where('form_id', $prpForm->id)->latest('id')->first();
            $values = collect($last?->data ?? [])->except(['date', 'time'])->all();
        }

        return $this->form($prpForm, new HaccpRecord(['data' => ['date' => today()->toDateString(), ...$values]]));
    }

    public function store(Request $request, HaccpForm $prpForm): RedirectResponse|JsonResponse
    {
        $branch = $this->requireBranch($this->portal);
        $outcome = $this->validator->validate($prpForm->fields(), $request->input('data'));

        $record = HaccpRecord::create([
            ...$outcome,
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'form_id' => $prpForm->id,
            'form_code' => $prpForm->code,
            'created_by' => $this->portal->user()->id,
            'updated_by' => $this->portal->user()->id,
        ]);
        $message = __($outcome['status'] === RecordValidator::DRAFT ? 'prp.record.flash.created_draft' : 'prp.record.flash.created');

        if ($request->expectsJson()) {
            return response()->json(['record' => $this->grid->row($prpForm, $record->load('author:id,name,name_en')), 'message' => $message], 201);
        }

        return redirect()->route('portal.prp.forms.show', $prpForm)->with('status', $message);
    }

    public function edit(HaccpForm $prpForm, HaccpRecord $prpRecord): View
    {
        $this->ensureInBranch($prpForm, $prpRecord);

        return $this->form($prpForm, $prpRecord);
    }

    public function update(Request $request, HaccpForm $prpForm, HaccpRecord $prpRecord): RedirectResponse|JsonResponse
    {
        $this->ensureInBranch($prpForm, $prpRecord);

        $prpRecord->update([
            ...$this->validator->validate($prpForm->fields(), $request->input('data')),
            'updated_by' => $this->portal->user()->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['record' => $this->grid->row($prpForm, $prpRecord->load('author:id,name,name_en')), 'message' => __('prp.record.flash.updated')]);
        }

        return redirect()->route('portal.prp.forms.show', $prpForm)->with('status', __('prp.record.flash.updated'));
    }

    public function destroy(Request $request, HaccpForm $prpForm, HaccpRecord $prpRecord): RedirectResponse|JsonResponse
    {
        $this->ensureInBranch($prpForm, $prpRecord);

        $prpRecord->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => __('prp.record.flash.deleted')]);
        }

        return redirect()->route('portal.prp.forms.show', $prpForm)->with('status', __('prp.record.flash.deleted'));
    }

    /**
     * A record is only reachable from its own form in its own (open) branch.
     */
    private function ensureInBranch(HaccpForm $form, HaccpRecord $record): ClientBranch
    {
        $branch = $this->requireBranch($this->portal);

        abort_unless($record->branch_id === $branch->id && $record->form_id === $form->id, 404);

        return $branch;
    }

    private function form(HaccpForm $form, HaccpRecord $record): View
    {
        return view('portal.prp.record-form', [
            'form' => $form->load('program'),
            'fields' => $form->fields(),
            'record' => $record,
        ]);
    }
}
