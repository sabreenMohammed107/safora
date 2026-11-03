<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ClientStatus;
use App\Enums\PlanModule;
use App\Enums\ProgramStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HaccpProgramRequest;
use App\Models\Client;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Models\HaccpProgramGroup;
use App\Models\Plan;
use App\Services\Forms\StandardForms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * HACCP command center — PRP programs (Sprint 3, prototype 0_HACCPCenter.html): the program strip
 * grouped by the 7 groups, and the program content always open for editing in both languages.
 */
class HaccpProgramController extends Controller
{
    public function index(Request $request): View
    {
        $groups = HaccpProgramGroup::query()->with('programs')->orderBy('sort_order')->get();
        $programs = $groups->flatMap->programs;
        $creating = $request->boolean('new');

        $selected = $creating ? null : ($programs->firstWhere('code', $request->string('program')->value()) ?? $programs->first());
        $formCounts = HaccpForm::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.haccp.programs', [
            'groups' => $groups,
            'program' => $creating || $selected === null
                ? new HaccpProgram(['code' => HaccpProgram::nextCode(), 'status' => ProgramStatus::Draft, 'icon' => 'fa-layer-group', 'group_id' => $groups->first()?->id])
                : $selected->load('forms.program'),
            'stats' => [
                'total' => $programs->count(),
                'active' => $programs->where('status', ProgramStatus::Active)->count(),
                'forms' => (int) ($formCounts[ProgramStatus::Active->value] ?? 0).' / '.(int) ($formCounts[ProgramStatus::Draft->value] ?? 0),
                'untranslated' => $programs->filter(fn (HaccpProgram $program): bool => $program->missingTranslations() !== [])->count(),
                'clients' => $this->clientsWithPrograms(),
            ],
        ]);
    }

    /**
     * Active clients whose current plan includes the PRP module (no manual assignment: they see every active program).
     */
    private function clientsWithPrograms(): int
    {
        $planIds = Plan::query()->with(['modules', 'includedPlan.modules'])->get()
            ->filter(fn (Plan $plan): bool => $plan->hasModule(PlanModule::Prp))
            ->modelKeys();

        return Client::query()
            ->where('status', ClientStatus::Active)
            ->whereHas('subscription', fn (Builder $query): Builder => $query->whereIn('plan_id', $planIds))
            ->count();
    }

    public function store(HaccpProgramRequest $request, StandardForms $standardForms): RedirectResponse
    {
        $program = DB::transaction(function () use ($request, $standardForms): HaccpProgram {
            $program = HaccpProgram::create([
                ...$request->programData(),
                'code' => HaccpProgram::nextCode(),
                'is_custom' => true,
                'sort_order' => (int) HaccpProgram::max('sort_order') + 1,
            ]);

            if ($request->boolean('with_standard_forms')) {
                $standardForms->createFor($program);
            }

            return $program;
        });

        return redirect()->route('admin.haccp.programs.index', ['program' => $program->code])
            ->with('status', __('haccp.flash.created', ['code' => $program->code]));
    }

    public function update(HaccpProgramRequest $request, HaccpProgram $program): RedirectResponse
    {
        $program->update($request->programData());

        return redirect()->route('admin.haccp.programs.index', ['program' => $program->code])
            ->with('status', __('haccp.flash.saved', ['code' => $program->code]));
    }

    /**
     * Only programs added by the admin may be deleted; the 22 library programs can be set to draft instead.
     */
    public function destroy(HaccpProgram $program): RedirectResponse
    {
        if (! $program->is_custom) {
            return back()->with('error', __('haccp.flash.library_locked'));
        }

        // Forms (and later their records) must be removed deliberately first; deleted forms go with the program.
        if ($program->forms()->exists()) {
            return back()->with('error', __('haccp.flash.has_forms', ['code' => $program->code]));
        }

        $program->delete();

        return redirect()->route('admin.haccp.programs.index')->with('status', __('haccp.flash.deleted', ['code' => $program->code]));
    }
}
