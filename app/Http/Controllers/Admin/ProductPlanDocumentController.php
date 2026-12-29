<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductPlanDocumentRequest;
use App\Models\HaccpPlanRef;
use App\Models\Product;
use App\Models\Sector;
use App\Services\Forms\FormText;
use App\Services\Haccp\ProductPlanDocument;
use App\Services\Haccp\RawMaterialLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * HACCP plans (5_HACCPPlans.html): every product is a HACCP plan. One plan document per product — the fixed
 * template sections plus its description, raw materials, flow, hazard analysis and CCP / OPRP plans.
 */
class ProductPlanDocumentController extends Controller
{
    public function __construct(
        private readonly ProductPlanDocument $documents,
        private readonly RawMaterialLibrary $raw,
    ) {}

    public function index(): RedirectResponse
    {
        $first = Product::query()->whereNull('client_id')->orderBy('code')->value('code');

        abort_if($first === null, 404);

        return redirect()->route('admin.haccp.product-plans.show', $first);
    }

    public function show(Product $product): View
    {
        abort_if($product->client_id !== null, 404);

        $refs = HaccpPlanRef::query()->whereIn('key', ['team', 'method', 'decision', 'prp', 'monitor', 'verify', 'deviation'])->pluck('data', 'key')
            ->map(fn (mixed $rows): mixed => is_array($rows) ? FormText::plainRows($rows) : $rows);

        return view('admin.haccp.product-plans.show', [
            'product' => $product,
            'picker' => $this->documents->picker(),
            'sectors' => Sector::query()->orderBy('key')->get(),
            'storageTypes' => $this->documents->storageTypes(),
            'plan' => $this->documents->build($product),
            'generalHazards' => $this->documents->generalHazards(),
            'library' => $this->raw->materials(),
            'refs' => $refs,
        ]);
    }

    public function update(ProductPlanDocumentRequest $request, Product $product): JsonResponse
    {
        abort_if($product->client_id !== null, 404);

        $this->documents->save($product, $request->plan());

        return response()->json([
            'message' => __('plans.flash.saved', ['name' => $product->name]),
            'plan' => $this->documents->build($product->fresh()),
        ]);
    }

    /**
     * The library row of one raw material (to add it to a recipe being edited).
     */
    public function material(string $key): JsonResponse
    {
        return response()->json($this->raw->row($key));
    }

    /**
     * The suggested recipe of the product (to restore it while editing).
     */
    public function suggested(Product $product): JsonResponse
    {
        return response()->json($this->raw->suggested($product->code));
    }
}
