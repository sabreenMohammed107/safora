<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\Product;
use App\Models\Sector;
use App\Services\ClientSectorService;
use App\Services\PortalCounts;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Products per branch (Sprint 8, 02_CLIENT_PORTAL.md): the company's allowed sectors and their products,
 * chosen for the open branch one sector at a time. The owner's "all branches" view shows the union of
 * every branch's products, read-only. Choosing needs products.manage.
 */
class ProductController extends Controller
{
    use RequiresBranch;

    public function __construct(private readonly PortalSession $portal) {}

    public function index(Request $request, PortalCounts $counts, ClientSectorService $sectorService): View
    {
        $client = $this->portal->user()->client;
        $branch = $this->portal->currentBranch();
        $sectors = $client->allowedSectors()
            ->withCount(['products' => fn (Builder $query) => $query->active()->visibleTo($client)])
            ->get()
            ->filter(fn (Sector $sector): bool => $sector->products_count > 0)
            ->sortBy(fn (Sector $sector): string => $sector->name)
            ->values();

        $filters = $request->validate([
            'sector' => ['nullable', 'string', 'max:64'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $sector = $sectors->firstWhere('key', $filters['sector'] ?? null) ?? $sectors->first();
        $branchIds = $branch ? [$branch->id] : $this->portal->branches()->pluck('id')->all();

        $chosen = DB::table('branch_products')
            ->whereIn('branch_id', $branchIds)
            ->get(['branch_id', 'product_id'])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('branch_id')->all());

        $sectorProducts = $sector === null ? collect() : Product::query()
            ->active()
            ->visibleTo($client)
            ->where('sector_id', $sector->id)
            ->get();

        $products = $sectorProducts
            // Searched in PHP: names are translatable JSON, and one sector holds at most a few hundred products.
            ->when($filters['q'] ?? null, fn ($products, string $search) => $products->filter(
                fn (Product $product): bool => collect($product->getTranslations('name'))->contains(fn (string $name): bool => mb_stripos($name, $search) !== false),
            ))
            ->sortBy(fn (Product $product): string => $product->name)
            ->values();

        return view('portal.products.index', [
            'branch' => $branch,
            'branches' => $this->portal->branches()->keyBy('id'),
            'sectors' => $sectors,
            'sector' => $sector,
            'products' => $products,
            'chosen' => $chosen,
            // Chosen products of the sector hidden by the search: re-posted so saving keeps them.
            'hiddenChosen' => $sectorProducts->pluck('id')->filter(fn (int $id): bool => $chosen->has($id))->diff($products->pluck('id'))->values(),
            'filters' => $filters,
            'sectorCounts' => $this->countsBySector($branchIds),
            'addableSectors' => $this->portal->user()->isOwner() && $branch !== null ? $sectorService->grantable($client) : collect(),
            'sectorSources' => $client->extraSectors()->get()->mapWithKeys(fn (Sector $extra): array => [$extra->id => $extra->pivot->source instanceof \BackedEnum ? $extra->pivot->source->value : (string) $extra->pivot->source])->all(),
            'branchProducts' => $counts->products()->groupBy(fn (Product $product): string => (string) $product->sector?->name)->sortKeys(),
        ]);
    }

    /**
     * Replaces the open branch's products of one sector with the ticked ones.
     */
    public function update(Request $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $client = $this->portal->user()->client;

        $sector = $client->allowedSectors()->where('key', $request->string('sector')->value())->firstOrFail();
        $allowedIds = Product::query()->active()->visibleTo($client)->where('sector_id', $sector->id)->pluck('id');

        $validated = $request->validate([
            'products' => ['array', 'max:1000'],
            'products.*' => ['integer', Rule::in($allowedIds->all())],
        ]);

        $this->syncSector($branch, $allowedIds->all(), array_map('intval', $validated['products'] ?? []));

        return redirect()->route('portal.products.index', ['sector' => $sector->key])
            ->with('status', __('products.flash.saved', ['branch' => $branch->name]));
    }

    /**
     * Removes one product from the open branch (the ✕ in the branch product list).
     */
    public function destroy(Product $product): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $branch->products()->detach($product->id);

        return back()->with('status', __('products.flash.removed', ['name' => $product->name, 'branch' => $branch->name]));
    }

    /**
     * @param  list<int>  $sectorProductIds
     * @param  list<int>  $selected
     */
    private function syncSector(ClientBranch $branch, array $sectorProductIds, array $selected): void
    {
        DB::transaction(function () use ($branch, $sectorProductIds, $selected): void {
            $branch->products()->detach(array_diff($sectorProductIds, $selected));
            $branch->products()->syncWithoutDetaching($selected);
        });
    }

    /**
     * How many products each sector has chosen in the given branches.
     *
     * @param  list<int>  $branchIds
     * @return array<int, int>
     */
    private function countsBySector(array $branchIds): array
    {
        return DB::table('branch_products')
            ->join('products', 'products.id', '=', 'branch_products.product_id')
            ->whereIn('branch_products.branch_id', $branchIds)
            ->groupBy('products.sector_id')
            ->selectRaw('products.sector_id, count(distinct branch_products.product_id) as total')
            ->pluck('total', 'sector_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }
}
