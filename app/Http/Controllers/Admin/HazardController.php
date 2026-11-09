<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\HazardGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HazardRequest;
use App\Models\Hazard;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Models\Sector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Hazard library: filter, add, edit, delete (soft — branch hazard analyses keep showing the hazard).
 * Each hazard's edit screen also lists where it is expected (its associations).
 */
class HazardController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', Rule::enum(HazardGroup::class)],
        ]);

        $hazards = Hazard::query()
            ->withCount('associations')
            ->when($filters['q'] ?? null, fn ($query, string $term) => $query->search($term))
            ->when($filters['group'] ?? null, fn ($query, string $group) => $query->inGroup(HazardGroup::from($group)))
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        return view('admin.haccp.hazards.index', ['hazards' => $hazards, 'filters' => $filters]);
    }

    public function create(): View
    {
        return $this->form(new Hazard(['group' => HazardGroup::Biological]));
    }

    public function store(HazardRequest $request): RedirectResponse
    {
        $hazard = DB::transaction(function () use ($request): Hazard {
            // Serialise code generation so two admins cannot get the same code.
            Hazard::withTrashed()->lockForUpdate()->count();

            $data = $request->hazardData();

            return Hazard::create([...$data, 'code' => Hazard::nextCode($data['group'])]);
        });

        return redirect()->route('admin.haccp.hazards.edit', $hazard)->with('status', __('hazards.flash.created', ['code' => $hazard->code]));
    }

    public function edit(Hazard $hazard): View
    {
        return $this->form($hazard->load(['associations' => fn ($query) => $query->with(['sector', 'product', 'stepType'])->orderBy('sector_id')->orderBy('id')]));
    }

    public function update(HazardRequest $request, Hazard $hazard): RedirectResponse
    {
        // The code carries the group's letter, so the group is fixed once the hazard exists.
        $hazard->update(Arr::except($request->hazardData(), 'group'));

        return redirect()->route('admin.haccp.hazards.edit', $hazard)->with('status', __('hazards.flash.saved', ['code' => $hazard->code]));
    }

    public function destroy(Hazard $hazard): RedirectResponse
    {
        $hazard->delete();

        return redirect()->route('admin.haccp.hazards.index')->with('status', __('hazards.flash.deleted', ['code' => $hazard->code]));
    }

    private function form(Hazard $hazard): View
    {
        return view('admin.haccp.hazards.form', [
            'hazard' => $hazard,
            'sectors' => Sector::query()->orderBy('key')->get(),
            'products' => Product::query()->whereNull('client_id')->orderBy('code')->get(),
            'stepTypes' => ProcessStepType::query()->orderBy('sort_order')->get(),
        ]);
    }
}
