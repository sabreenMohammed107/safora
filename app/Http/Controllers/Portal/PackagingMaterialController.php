<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\PackagingType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PackagingMaterialRequest;
use App\Models\PackagingMaterial;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The company's packaging materials (shared by all its branches): list, add, edit, delete (soft). The
 * `packagingMaterial` binding is company-scoped.
 */
class PackagingMaterialController extends Controller
{
    public function __construct(private readonly PortalSession $portal) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return view('portal.materials.packaging.index', [
            'materials' => $this->portal->user()->client->packagingMaterials()
                ->withCount('productDescriptions')
                ->when($filters['q'] ?? null, fn ($query, string $term) => $query->search($term))
                ->orderBy('code')
                ->paginate(25)
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('portal.materials.packaging.form', ['material' => new PackagingMaterial(['active' => true, 'food_contact' => true, 'material_type' => PackagingType::Plastic])]);
    }

    public function store(PackagingMaterialRequest $request): RedirectResponse
    {
        $client = $this->portal->user()->client;

        $material = DB::transaction(function () use ($request, $client): PackagingMaterial {
            // Serialise code generation within the company.
            $client->packagingMaterials()->withTrashed()->lockForUpdate()->count();

            return $client->packagingMaterials()->create([...$request->materialData(), 'code' => PackagingMaterial::nextCodeFor($client)]);
        });

        return redirect()->route('portal.packaging-materials.index')->with('status', __('materials.flash.created', ['code' => $material->code]));
    }

    public function edit(PackagingMaterial $packagingMaterial): View
    {
        return view('portal.materials.packaging.form', ['material' => $packagingMaterial]);
    }

    public function update(PackagingMaterialRequest $request, PackagingMaterial $packagingMaterial): RedirectResponse
    {
        $packagingMaterial->update($request->materialData());

        return redirect()->route('portal.packaging-materials.index')->with('status', __('materials.flash.saved', ['code' => $packagingMaterial->code]));
    }

    public function destroy(PackagingMaterial $packagingMaterial): RedirectResponse
    {
        $packagingMaterial->delete();

        return redirect()->route('portal.packaging-materials.index')->with('status', __('materials.flash.deleted', ['code' => $packagingMaterial->code]));
    }
}
