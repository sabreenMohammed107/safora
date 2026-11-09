<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\RawMaterialRequest;
use App\Models\RawMaterial;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The company's raw materials (shared by all its branches): list, add, edit, delete (soft — product
 * descriptions keep showing a removed material). The `rawMaterial` binding is company-scoped.
 */
class RawMaterialController extends Controller
{
    public function __construct(private readonly PortalSession $portal) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return view('portal.materials.raw.index', [
            'materials' => $this->portal->user()->client->rawMaterials()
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
        return view('portal.materials.raw.form', ['material' => new RawMaterial(['active' => true, 'allergens' => []])]);
    }

    public function store(RawMaterialRequest $request): RedirectResponse
    {
        $client = $this->portal->user()->client;

        $material = DB::transaction(function () use ($request, $client): RawMaterial {
            // Serialise code generation within the company.
            $client->rawMaterials()->withTrashed()->lockForUpdate()->count();

            return $client->rawMaterials()->create([...$request->materialData(), 'code' => RawMaterial::nextCodeFor($client)]);
        });

        return redirect()->route('portal.raw-materials.index')->with('status', __('materials.flash.created', ['code' => $material->code]));
    }

    public function edit(RawMaterial $rawMaterial): View
    {
        return view('portal.materials.raw.form', ['material' => $rawMaterial]);
    }

    public function update(RawMaterialRequest $request, RawMaterial $rawMaterial): RedirectResponse
    {
        $rawMaterial->update($request->materialData());

        return redirect()->route('portal.raw-materials.index')->with('status', __('materials.flash.saved', ['code' => $rawMaterial->code]));
    }

    public function destroy(RawMaterial $rawMaterial): RedirectResponse
    {
        $rawMaterial->delete();

        return redirect()->route('portal.raw-materials.index')->with('status', __('materials.flash.deleted', ['code' => $rawMaterial->code]));
    }
}
