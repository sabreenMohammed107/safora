<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\HaccpProgram;
use App\Models\HaccpProgramCustom;
use App\Models\HaccpProgramRevision;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Customize for my facility" (02_CLIENT_PORTAL.md, requires prp.customize — company managers by
 * default): the company's own text per program field, saved as a draft or as internally reviewed
 * (which needs a reference, evidence, reviewer and approver), each save logged with a new version;
 * restoring drops the facility version and the SAFORA template applies again.
 */
class PrpCustomizationController extends Controller
{
    public function __construct(private readonly PortalSession $portal) {}

    public function edit(HaccpProgram $prpProgram): View
    {
        return view('portal.prp.customize', [
            'program' => $prpProgram,
            'custom' => $this->custom($prpProgram),
        ]);
    }

    public function update(Request $request, HaccpProgram $prpProgram): RedirectResponse
    {
        $reviewed = $request->input('action') === 'reviewed';
        $rules = ['action' => ['required', Rule::in(['draft', 'reviewed'])]];

        foreach (HaccpProgramCustom::FIELDS as $field) {
            $rules['fields.'.$field.'.ar'] = ['nullable', 'string', 'max:5000'];
            $rules['fields.'.$field.'.en'] = ['nullable', 'string', 'max:5000'];
        }

        foreach (['reference', 'evidence', 'reviewer', 'approver'] as $key) {
            $rules['review.'.$key] = [$reviewed ? 'required' : 'nullable', 'string', 'max:255'];
        }

        $request->validate($rules, ['review.*.required' => __('prp.customize.review_required')]);

        $fields = collect(HaccpProgramCustom::FIELDS)
            ->mapWithKeys(fn (string $field): array => [$field => [
                'ar' => trim((string) $request->input('fields.'.$field.'.ar')),
                'en' => trim((string) $request->input('fields.'.$field.'.en')),
            ]])
            ->filter(fn (array $text): bool => $text['ar'] !== '' || $text['en'] !== '')
            ->all();

        $review = collect(['reference', 'evidence', 'reviewer', 'approver'])
            ->mapWithKeys(fn (string $key): array => [$key => trim((string) $request->input('review.'.$key))])
            ->all();

        $custom = DB::transaction(function () use ($prpProgram, $fields, $review, $reviewed): HaccpProgramCustom {
            $custom = HaccpProgramCustom::query()
                ->lockForUpdate()
                ->firstOrNew(['client_id' => $this->portal->user()->client_id, 'program_id' => $prpProgram->id]);

            $custom->fill([
                'fields' => $fields,
                'review' => $review,
                'status' => $reviewed ? HaccpProgramCustom::REVIEWED : HaccpProgramCustom::DRAFT,
                'version' => $custom->exists ? $custom->version + 1 : 1,
            ])->save();

            $this->log($prpProgram, $custom->version, $reviewed ? 'reviewed' : 'saved', $custom->status);

            return $custom;
        });

        return redirect()->route('portal.prp.show', $prpProgram)
            ->with('status', __($reviewed ? 'prp.customize.flash.reviewed' : 'prp.customize.flash.saved', ['version' => $custom->version]));
    }

    public function destroy(HaccpProgram $prpProgram): RedirectResponse
    {
        DB::transaction(function () use ($prpProgram): void {
            $custom = $this->custom($prpProgram);

            if ($custom !== null) {
                $custom->delete();
                $this->log($prpProgram, $custom->version, 'restored', null);
            }
        });

        return redirect()->route('portal.prp.show', $prpProgram)->with('status', __('prp.customize.flash.restored'));
    }

    private function custom(HaccpProgram $program): ?HaccpProgramCustom
    {
        return HaccpProgramCustom::query()->where('client_id', $this->portal->user()->client_id)->where('program_id', $program->id)->first();
    }

    private function log(HaccpProgram $program, int $version, string $action, ?string $status): void
    {
        HaccpProgramRevision::create([
            'client_id' => $this->portal->user()->client_id,
            'program_id' => $program->id,
            'version' => $version,
            'action' => $action,
            'status' => $status,
            'person' => $this->portal->user()->name,
            'created_at' => now(),
        ]);
    }
}
