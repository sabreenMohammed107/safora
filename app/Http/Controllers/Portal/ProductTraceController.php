<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\WorksOnProductPlans;
use App\Models\ClientBranch;
use App\Models\Product;
use App\Services\Haccp\LibrarySchema;
use App\Services\Haccp\ProductTraceDocument;
use App\Services\PortalSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Traceability & recall in the portal (11_ClientCenter "التتبع والاستدعاء"): one trace file per branch
 * product, the same eleven forms TR-F01 … TR-F11 as SAFORA's file (6_TraceabilityRecall). A branch reads
 * SAFORA's file until its first save keeps its own copy; "restore" drops the copy. In "all branches" mode
 * the files are read-only.
 */
class ProductTraceController extends Controller
{
    use WorksOnProductPlans;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductTraceDocument $traces,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:64'],
        ]);

        $branch = $this->portal->currentBranch();
        $products = $this->planProducts();
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        $visible = $products
            ->filter(fn (Product $product): bool => blank($filters['sector'] ?? null) || $product->sector?->key === $filters['sector'])
            ->filter(fn (Product $product): bool => $search === '' || str_contains(
                mb_strtolower(implode(' ', ['TR-'.$product->code, (string) $product->batch_code, ...array_values($product->getTranslations('name'))])),
                $search,
            ))
            ->values();

        return view('portal.product-trace.index', [
            'branch' => $branch,
            'products' => $visible,
            'total' => $products->count(),
            'copies' => $branch ? $this->traces->branchFiles($branch) : collect(),
            'forms' => collect(LibrarySchema::traceTabs())->map(fn (array $tab, string $key): array => ['code' => $tab['code'], 'label' => __('library.trace.tabs.'.$key)])->values(),
            'sectors' => $products->pluck('sector')->filter()->unique('id')->sortBy('name')->values(),
            'filters' => $filters,
        ]);
    }

    public function show(Product $planProduct): View
    {
        $this->ensurePlanInView($planProduct);

        $branch = $this->portal->currentBranch();
        $inBranch = $branch !== null && $branch->products()->whereKey($planProduct->id)->exists();
        $copy = $inBranch ? $this->traces->branchFile($branch, $planProduct) : null;

        return view('portal.product-trace.show', [
            'product' => $planProduct,
            'branch' => $branch,
            'copy' => $copy?->loadMissing('editor:id,name,name_en'),
            'trace' => $this->traces->build($planProduct, $copy),
            'tabs' => $this->traces->formSchema(),
            'canEdit' => $inBranch,
        ]);
    }

    public function update(Request $request, Product $planProduct): JsonResponse
    {
        $branch = $this->traceBranch($planProduct);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
            'records' => ['required', 'array'],
            'records.*' => ['array', 'max:200'],
            'records.*.*' => ['array'],
            'records.*.*.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $records = array_intersect_key($data['records'], LibrarySchema::traceTabs());
        $copy = $this->traces->saveForBranch($branch, $planProduct, $data['notes'] ?? null, $records, $this->portal->user());

        return response()->json([
            'message' => __('trace.portal.flash.saved', ['name' => $planProduct->name, 'branch' => $branch->name]),
            'trace' => $this->traces->build($planProduct->fresh(), $copy),
        ]);
    }

    public function destroy(Product $planProduct): RedirectResponse
    {
        $branch = $this->traceBranch($planProduct);

        $this->traces->restoreForBranch($branch, $planProduct, $this->portal->user());

        return redirect()->route('portal.product-trace.show', $planProduct->code)
            ->with('status', __('trace.portal.flash.restored', ['code' => $planProduct->code, 'branch' => $branch->name]));
    }

    /**
     * The open branch, which must make the product: its copy is the one being changed. "All branches" is read-only.
     */
    private function traceBranch(Product $product): ClientBranch
    {
        $branch = $this->portal->currentBranch();

        abort_if($branch === null, 422, __('trace.portal.choose_branch'));
        abort_unless($branch->products()->whereKey($product->id)->exists(), 404);

        return $branch;
    }
}
