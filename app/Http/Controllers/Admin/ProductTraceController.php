<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sector;
use App\Services\Haccp\LibrarySchema;
use App\Services\Haccp\ProductPlanDocument;
use App\Services\Haccp\ProductTraceDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Traceability & recall (6_TraceabilityRecall.html): a trace file per product — the eleven forms TR-F01 …
 * TR-F11 generated from one template and the product's data, editable and resettable per product.
 */
class ProductTraceController extends Controller
{
    public function __construct(
        private readonly ProductTraceDocument $traces,
        private readonly ProductPlanDocument $documents,
    ) {}

    public function index(): RedirectResponse
    {
        $first = Product::query()->whereNull('client_id')->orderBy('code')->value('code');

        abort_if($first === null, 404);

        return redirect()->route('admin.haccp.product-trace.show', $first);
    }

    public function show(Product $product): View
    {
        abort_if($product->client_id !== null, 404);

        return view('admin.haccp.product-trace.show', [
            'product' => $product,
            'picker' => $this->documents->picker('TR'),
            'sectors' => Sector::query()->orderBy('key')->get(),
            'storageTypes' => $this->documents->storageTypes(),
            'trace' => $this->traces->build($product),
            'edited' => $this->traces->editedCodes(),
            'tabs' => $this->traces->formSchema(),
        ]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        abort_if($product->client_id !== null, 404);

        $tabs = array_keys(LibrarySchema::traceTabs());
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
            'records' => ['required', 'array'],
            'records.*' => ['array', 'max:200'],
            'records.*.*' => ['array'],
            'records.*.*.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->traces->save($product, $data['notes'] ?? null, array_intersect_key($data['records'], array_flip($tabs)));

        return response()->json([
            'message' => __('trace.flash.saved', ['name' => $product->name]),
            'trace' => $this->traces->build($product->fresh()),
        ]);
    }

    public function destroy(Product $product): RedirectResponse
    {
        abort_if($product->client_id !== null, 404);

        $this->traces->reset($product);

        return redirect()->route('admin.haccp.product-trace.show', $product->code)->with('status', __('trace.flash.reset'));
    }
}
