<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorageTypeRequest;
use App\Models\StorageType;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Reference data: storage types (DRY, CHILLED…). A type still used by products cannot be deleted.
 */
class StorageTypeController extends Controller
{
    public function index(): View
    {
        return view('admin.reference.storage-types.index', [
            'storageTypes' => StorageType::query()->withCount('products')->orderBy('sort_order')->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.reference.storage-types.form', [
            'storageType' => new StorageType(['active' => true, 'sort_order' => (int) StorageType::query()->max('sort_order') + 1]),
        ]);
    }

    public function store(StorageTypeRequest $request): RedirectResponse
    {
        $storageType = StorageType::create([...$request->storageTypeData(), 'code' => $request->string('code')->value()]);

        return redirect()->route('admin.reference.storage-types.index')->with('status', __('reference.flash.created', ['code' => $storageType->code]));
    }

    public function edit(StorageType $storageType): View
    {
        return view('admin.reference.storage-types.form', ['storageType' => $storageType]);
    }

    public function update(StorageTypeRequest $request, StorageType $storageType): RedirectResponse
    {
        $storageType->update($request->storageTypeData());

        return redirect()->route('admin.reference.storage-types.index')->with('status', __('reference.flash.saved', ['code' => $storageType->code]));
    }

    public function destroy(StorageType $storageType): RedirectResponse
    {
        $products = $storageType->products()->count();

        if ($products > 0) {
            return back()->with('error', __('reference.flash.in_use_products', ['code' => $storageType->code, 'count' => $products]));
        }

        $storageType->delete();

        return redirect()->route('admin.reference.storage-types.index')->with('status', __('reference.flash.deleted', ['code' => $storageType->code]));
    }
}
