<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ControlClass;
use App\Enums\ProgramStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ControlPointRequest;
use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * CCP / OPRP library (Sprint 6, prototype 10_CCPLibrary.html): each point links a critical limit,
 * scores its hazard, records the decision tree and carries the monitoring plan.
 */
class HaccpControlPointController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'class' => ['nullable', Rule::enum(ControlClass::class)],
            'status' => ['nullable', Rule::enum(ProgramStatus::class)],
        ]);

        $points = HaccpControlPoint::query()
            ->with('criticalLimit')
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $query->where(fn ($inner) => $inner->where('code', 'like', $like)->orWhere('step->ar', 'like', $like)->orWhere('step->en', 'like', $like));
            })
            ->when($filters['class'] ?? null, fn ($query, string $class) => $query->where('control_class', $class))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        return view('admin.haccp.points.index', ['points' => $points, 'filters' => $filters, 'hazards' => $this->hazards()]);
    }

    public function create(): View
    {
        return $this->form(new HaccpControlPoint([
            'code' => HaccpControlPoint::nextCode(),
            'control_class' => ControlClass::Pending,
            'status' => ProgramStatus::Draft,
            'decision' => [],
            'monitoring' => [],
        ]));
    }

    public function store(ControlPointRequest $request): RedirectResponse
    {
        $point = DB::transaction(function () use ($request): HaccpControlPoint {
            HaccpControlPoint::withTrashed()->lockForUpdate()->count();

            return HaccpControlPoint::create([...$request->pointData(), 'code' => HaccpControlPoint::nextCode()]);
        });

        return redirect()->route('admin.haccp.points.edit', $point)->with('status', __('library.points.flash.created', ['code' => $point->code]));
    }

    public function edit(HaccpControlPoint $point): View
    {
        return $this->form($point->load('criticalLimit'));
    }

    public function update(ControlPointRequest $request, HaccpControlPoint $point): RedirectResponse
    {
        $point->update($request->pointData());

        return redirect()->route('admin.haccp.points.edit', $point)->with('status', __('library.points.flash.saved', ['code' => $point->code]));
    }

    public function destroy(HaccpControlPoint $point): RedirectResponse
    {
        $point->delete();

        return redirect()->route('admin.haccp.points.index')->with('status', __('library.points.flash.deleted', ['code' => $point->code]));
    }

    private function form(HaccpControlPoint $point): View
    {
        return view('admin.haccp.points.form', [
            'point' => $point,
            'limits' => HaccpCriticalLimit::query()->orderBy('code')->get(),
            'hazards' => $this->hazards(),
        ]);
    }

    /**
     * The hazard bank keyed by code.
     *
     * @return array<string, array<string, mixed>>
     */
    private function hazards(): array
    {
        return collect(HaccpPlanRef::rows('hazards'))->keyBy('code')->all();
    }
}
