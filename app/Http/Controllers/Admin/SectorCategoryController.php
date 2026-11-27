<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SectorCategoryRequest;
use App\Models\Sector;
use App\Models\SectorCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Client categories (CAT-…, 11_ClientCenter "تصنيفات القطاعات"): the sectors each one grants its clients,
 * and whether the public registration form offers it. A category with clients is deactivated, not deleted.
 */
class SectorCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => SectorCategory::query()->with('sectors')->withCount('clients')->orderBy('code')->get(),
            'sectors' => Sector::query()->orderBy('key')->get(),
            'icons' => SectorCategoryRequest::ICONS,
        ]);
    }

    public function store(SectorCategoryRequest $request): RedirectResponse
    {
        $category = DB::transaction(function () use ($request): SectorCategory {
            SectorCategory::query()->lockForUpdate()->count();

            $category = SectorCategory::create([...$request->categoryData(), 'code' => $this->nextCode()]);
            $category->sectors()->sync($request->sectorIds());

            return $category;
        });

        return redirect()->route('admin.categories.index')->with('status', __('admin.categories.flash.created', ['name' => $category->name]));
    }

    public function update(SectorCategoryRequest $request, SectorCategory $category): RedirectResponse
    {
        DB::transaction(function () use ($request, $category): void {
            $category->update($request->categoryData());
            $category->sectors()->sync($request->sectorIds());
        });

        return redirect()->route('admin.categories.index')->with('status', __('admin.categories.flash.saved', ['name' => $category->name]));
    }

    public function toggle(SectorCategory $category): RedirectResponse
    {
        $category->update(['active' => ! $category->active]);

        return redirect()->route('admin.categories.index')
            ->with('status', __($category->active ? 'admin.categories.flash.activated' : 'admin.categories.flash.deactivated', ['name' => $category->name]));
    }

    public function destroy(SectorCategory $category): RedirectResponse
    {
        $clients = $category->clients()->count();

        if ($clients > 0) {
            return back()->with('error', __('admin.categories.flash.in_use', ['name' => $category->name, 'count' => $clients]));
        }

        $category->delete();

        return redirect()->route('admin.categories.index')->with('status', __('admin.categories.flash.deleted', ['name' => $category->name]));
    }

    /**
     * The next free category code, e.g. CAT-08.
     */
    private function nextCode(): string
    {
        $highest = SectorCategory::query()->where('code', 'like', 'CAT-%')->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('CAT-%02d', $highest + 1);
    }
}
