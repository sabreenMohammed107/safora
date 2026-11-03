<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\HaccpForm;
use App\Models\HaccpRecord;
use App\Services\Forms\RecordValidator;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Records of one form in the open branch (Sprint 7): add (optionally from the last record), edit,
 * delete. Values are validated against the form's record fields; empty required fields keep the record
 * "incomplete" (draft). Route permissions: records.create / records.edit / records.delete.
 */
class FormRecordController extends Controller
{
    use RequiresBranch;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly RecordValidator $validator,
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

    public function store(Request $request, HaccpForm $prpForm): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $outcome = $this->validator->validate($prpForm->fields(), $request->input('data'));

        HaccpRecord::create([
            ...$outcome,
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'form_id' => $prpForm->id,
            'form_code' => $prpForm->code,
            'created_by' => $this->portal->user()->id,
            'updated_by' => $this->portal->user()->id,
        ]);

        return redirect()->route('portal.prp.forms.show', $prpForm)
            ->with('status', __($outcome['status'] === RecordValidator::DRAFT ? 'prp.record.flash.created_draft' : 'prp.record.flash.created'));
    }

    public function edit(HaccpForm $prpForm, HaccpRecord $prpRecord): View
    {
        $this->ensureInBranch($prpForm, $prpRecord);

        return $this->form($prpForm, $prpRecord);
    }

    public function update(Request $request, HaccpForm $prpForm, HaccpRecord $prpRecord): RedirectResponse
    {
        $this->ensureInBranch($prpForm, $prpRecord);

        $prpRecord->update([
            ...$this->validator->validate($prpForm->fields(), $request->input('data')),
            'updated_by' => $this->portal->user()->id,
        ]);

        return redirect()->route('portal.prp.forms.show', $prpForm)->with('status', __('prp.record.flash.updated'));
    }

    public function destroy(HaccpForm $prpForm, HaccpRecord $prpRecord): RedirectResponse
    {
        $this->ensureInBranch($prpForm, $prpRecord);

        $prpRecord->delete();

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
