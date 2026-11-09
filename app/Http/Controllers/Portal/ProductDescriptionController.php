<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Http\Requests\Portal\ProductDescriptionRequest;
use App\Models\ClientBranch;
use App\Models\Product;
use App\Models\ProductDescription;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Product descriptions of the open branch: one per product the branch makes, with its composition from
 * the company's raw materials, its packaging, and the allergens those materials carry. A product that
 * is not one of the open branch's products is a 404.
 */
class ProductDescriptionController extends Controller
{
    use RequiresBranch;

    public function __construct(private readonly PortalSession $portal) {}

    public function index(): View
    {
        $branch = $this->requireBranch($this->portal);

        return view('portal.product-descriptions.index', [
            'branch' => $branch,
            'products' => $branch->products()->with('sector')->orderBy('code')->get(),
            'descriptions' => ProductDescription::query()
                ->where('branch_id', $branch->id)
                ->with(['rawMaterials', 'packagingMaterials'])
                ->get()
                ->keyBy('product_id'),
        ]);
    }

    public function edit(Product $product): View
    {
        $branch = $this->requireBranch($this->portal);
        $this->ensureBranchProduct($branch, $product);

        $description = $this->descriptionOf($branch, $product)->load(['rawMaterials', 'packagingMaterials']);
        $client = $this->portal->user()->client;

        return view('portal.product-descriptions.form', [
            'branch' => $branch,
            'product' => $product,
            'description' => $description,
            'rawMaterials' => $client->rawMaterials()->where('active', true)->orderBy('code')->get()->merge($description->rawMaterials)->unique('id')->values(),
            'packagingMaterials' => $client->packagingMaterials()->where('active', true)->orderBy('code')->get()->merge($description->packagingMaterials)->unique('id')->values(),
        ]);
    }

    public function update(ProductDescriptionRequest $request, Product $product): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $this->ensureBranchProduct($branch, $product);

        $description = DB::transaction(function () use ($request, $branch, $product): ProductDescription {
            $description = $this->descriptionOf($branch, $product);

            $description->fill([
                ...$request->descriptionData(),
                'client_id' => $branch->client_id,
                'version' => $description->exists ? $description->version + 1 : 1,
                'updated_by' => $this->portal->user()->id,
            ])->save();

            $description->rawMaterials()->sync($request->composition());
            $description->packagingMaterials()->sync($request->packagingIds());

            return $description;
        });

        return redirect()->route('portal.product-descriptions.edit', $product)
            ->with('status', __('materials.description.flash.saved', ['product' => $product->name, 'version' => $description->version]));
    }

    private function descriptionOf(ClientBranch $branch, Product $product): ProductDescription
    {
        return ProductDescription::query()->firstOrNew(['branch_id' => $branch->id, 'product_id' => $product->id]);
    }

    private function ensureBranchProduct(ClientBranch $branch, Product $product): void
    {
        abort_unless($branch->products()->whereKey($product->id)->exists(), 404);
    }
}
