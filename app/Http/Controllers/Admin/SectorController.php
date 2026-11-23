<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SectorRequest;
use App\Models\Sector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Reference data: food sectors (SEC-…). A sector that still has products cannot be deleted.
 */
class SectorController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $sectors = Sector::query()
            ->withCount(['products', 'categories'])
            ->when($filters['q'] ?? null, fn ($query, string $term) => $query->where(fn ($inner) => $inner
                ->where('key', 'like', '%'.$term.'%')
                ->orWhere('name->ar', 'like', '%'.$term.'%')
                ->orWhere('name->en', 'like', '%'.$term.'%')))
            ->orderBy('key')
            ->get();

        return view('admin.reference.sectors.index', ['sectors' => $sectors, 'filters' => $filters]);
    }

    public function create(): View
    {
        return view('admin.reference.sectors.form', ['sector' => new Sector(['active' => true])]);
    }

    public function store(SectorRequest $request): RedirectResponse
    {
        $sector = DB::transaction(function () use ($request): Sector {
            Sector::query()->lockForUpdate()->count();

            return Sector::create([...$request->sectorData(), 'key' => $this->nextKey()]);
        });

        return redirect()->route('admin.reference.sectors.index')->with('status', __('reference.flash.created', ['code' => $sector->key]));
    }

    public function edit(Sector $sector): View
    {
        return view('admin.reference.sectors.form', ['sector' => $sector->loadCount('products')]);
    }

    public function update(SectorRequest $request, Sector $sector): RedirectResponse
    {
        $sector->update($request->sectorData());

        return redirect()->route('admin.reference.sectors.index')->with('status', __('reference.flash.saved', ['code' => $sector->key]));
    }

    public function destroy(Sector $sector): RedirectResponse
    {
        $products = $sector->products()->count();

        if ($products > 0) {
            return back()->with('error', __('reference.flash.in_use_products', ['code' => $sector->key, 'count' => $products]));
        }

        $sector->delete();

        return redirect()->route('admin.reference.sectors.index')->with('status', __('reference.flash.deleted', ['code' => $sector->key]));
    }

    /**
     * The next free sector key, e.g. SEC-18.
     */
    private function nextKey(): string
    {
        $highest = Sector::query()->where('key', 'like', 'SEC-%')->pluck('key')
            ->map(fn (string $key): int => (int) substr($key, 4))
            ->max() ?? 0;

        return sprintf('SEC-%02d', $highest + 1);
    }
}
