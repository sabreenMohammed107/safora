<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\HazardGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GeneralHazardRequest;
use App\Models\GeneralHazard;
use App\Models\Hazard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Reference data: the general hazard library (LH-…) used by template stages, each linked to the Saudi
 * register hazards (HZ-…) it covers. A hazard still expected at a stage cannot be deleted.
 */
class GeneralHazardController extends Controller
{
    /** How many of the riskiest stages each hazard card lists. */
    private const int TOP_STAGES = 4;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', Rule::enum(HazardGroup::class)],
        ]);

        $hazards = GeneralHazard::query()
            ->with([
                'saudiHazards',
                'riskiestStageHazards' => fn ($query) => $query->limit(self::TOP_STAGES)->with('stage.product'),
            ])
            ->when($filters['q'] ?? null, fn ($query, string $term) => $query->search($term))
            ->when($filters['group'] ?? null, fn ($query, string $group) => $query->where('group', $group))
            ->orderBy('code')
            ->get();

        return view('admin.reference.hazards.index', [
            'hazards' => $hazards,
            'usage' => GeneralHazard::usageSummaries($hazards->modelKeys()),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return $this->form(new GeneralHazard(['group' => HazardGroup::Biological, 'active' => true]));
    }

    public function store(GeneralHazardRequest $request): RedirectResponse
    {
        $hazard = DB::transaction(function () use ($request): GeneralHazard {
            GeneralHazard::query()->lockForUpdate()->count();

            $hazard = GeneralHazard::create([...$request->hazardData(), 'code' => GeneralHazard::nextCode()]);
            $hazard->saudiHazards()->sync($request->saudiHazardIds());

            return $hazard;
        });

        return redirect()->route('admin.reference.general-hazards.index')->with('status', __('reference.flash.created', ['code' => $hazard->code]));
    }

    public function edit(GeneralHazard $generalHazard): View
    {
        return $this->form($generalHazard->load(['saudiHazards', 'stageHazards.stage.product']));
    }

    public function update(GeneralHazardRequest $request, GeneralHazard $generalHazard): RedirectResponse
    {
        DB::transaction(function () use ($request, $generalHazard): void {
            $generalHazard->update($request->hazardData());
            $generalHazard->saudiHazards()->sync($request->saudiHazardIds());
        });

        return redirect()->route('admin.reference.general-hazards.index')->with('status', __('reference.flash.saved', ['code' => $generalHazard->code]));
    }

    public function destroy(GeneralHazard $generalHazard): RedirectResponse
    {
        $stages = $generalHazard->stageHazards()->count();

        if ($stages > 0) {
            return back()->with('error', __('reference.flash.hazard_in_use', ['code' => $generalHazard->code, 'count' => $stages]));
        }

        $generalHazard->delete();

        return redirect()->route('admin.reference.general-hazards.index')->with('status', __('reference.flash.deleted', ['code' => $generalHazard->code]));
    }

    private function form(GeneralHazard $hazard): View
    {
        return view('admin.reference.hazards.form', [
            'hazard' => $hazard,
            'saudiHazards' => Hazard::query()->orderBy('code')->get(),
        ]);
    }
}
