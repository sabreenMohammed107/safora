<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\GeneralHazard;
use App\Models\HaccpPlan;
use App\Models\ProcessFlow;
use App\Models\Product;
use App\Models\ProductDescription;
use App\Models\Sector;
use App\Models\StorageType;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Reference data: the catalog products. Each product is a HACCP plan — one sector, one storage type and
 * its own stages with their hazards and critical limits. A product a branch already works with cannot be
 * deleted (deactivate it instead).
 */
class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'integer'],
            'storage' => ['nullable', 'integer'],
        ]);

        $products = Product::query()
            ->whereNull('client_id')
            ->with(['sector', 'storageType'])
            ->withCount('stages')
            ->when($filters['q'] ?? null, fn ($query, string $term) => $query->search($term))
            ->when($filters['sector'] ?? null, fn ($query, int $id) => $query->where('sector_id', $id))
            ->when($filters['storage'] ?? null, fn ($query, int $id) => $query->where('storage_type_id', $id))
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        return view('admin.reference.products.index', ['products' => $products, 'filters' => $filters, ...$this->lookups()]);
    }

    public function create(): View
    {
        return $this->form(new Product(['active' => true]));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request): Product {
            Product::query()->lockForUpdate()->count();

            return Product::create([...$request->productData(), 'code' => $this->nextCode()]);
        });

        return redirect()->route('admin.reference.products.show', $product)->with('status', __('reference.flash.created', ['code' => $product->code]));
    }

    /**
     * The product's HACCP plan: its details, the plan table (hazard, S×L, class, critical limit per stage),
     * the flow diagram from its stages, and the stage editor.
     */
    public function show(Product $product, RiskClassifier $classifier): View
    {
        abort_if($product->client_id !== null, 404);

        $product->load([
            'sector', 'storageType',
            'stages.hazards' => fn ($query) => $query->with(['generalHazard.saudiHazards', 'criticalLimits'])->orderBy('id'),
        ]);

        return view('admin.reference.products.show', [
            'product' => $product,
            'generalHazards' => GeneralHazard::query()->orderBy('code')->get(),
            'riskClasses' => ['map' => $classifier->map(), 'options' => $classifier->options()],
        ]);
    }

    public function edit(Product $product): View
    {
        abort_if($product->client_id !== null, 404);

        return $this->form($product);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        abort_if($product->client_id !== null, 404);

        $product->update($request->productData());

        return redirect()->route('admin.reference.products.index')->with('status', __('reference.flash.saved', ['code' => $product->code]));
    }

    public function destroy(Product $product): RedirectResponse
    {
        abort_if($product->client_id !== null, 404);

        if ($this->isInUse($product)) {
            return back()->with('error', __('reference.flash.product_in_use', ['code' => $product->code]));
        }

        $product->delete();

        return redirect()->route('admin.reference.products.index')->with('status', __('reference.flash.deleted', ['code' => $product->code]));
    }

    private function form(Product $product): View
    {
        return view('admin.reference.products.form', ['product' => $product, ...$this->lookups()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lookups(): array
    {
        return [
            'sectors' => Sector::query()->orderBy('key')->get(),
            'storageTypes' => StorageType::query()->orderBy('sort_order')->get(),
        ];
    }

    /**
     * Whether any branch already works with the product (its catalog, flows, descriptions or plans).
     */
    private function isInUse(Product $product): bool
    {
        return DB::table('branch_products')->where('product_id', $product->id)->exists()
            || ProcessFlow::query()->where('product_id', $product->id)->exists()
            || ProductDescription::query()->where('product_id', $product->id)->exists()
            || HaccpPlan::query()->where('product_id', $product->id)->exists();
    }

    /**
     * The next free product code, e.g. PRD-0361.
     */
    private function nextCode(): string
    {
        $highest = Product::query()->where('code', 'like', 'PRD-%')->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('PRD-%04d', $highest + 1);
    }
}
