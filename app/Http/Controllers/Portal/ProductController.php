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
use App\Services\ProductCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Products per branch (Sprint 8, 02_CLIENT_PORTAL.md): the company's allowed sectors and their products,
 * chosen for the open branch either across all the company's sectors («كل قطاعاتي», the default) or one
 * sector at a time. The owner's "all branches" view shows the union of every branch's products, read-only.
 * Choosing needs products.manage. The catalogue search looks at every SAFORA sector, so a product in a
 * sector the company hasn't added can be found and taken in one step instead of being requested.
 */
class ProductController extends Controller
{
    use RequiresBranch;

    /** The «كل قطاعاتي» tab: every allowed sector at once. */
    public const ALL_SECTORS = 'all';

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
        // No (or an unknown) sector = «كل قطاعاتي».
        $sector = $sectors->firstWhere('key', $filters['sector'] ?? null);
        $branchIds = $branch ? [$branch->id] : $this->portal->branches()->pluck('id')->all();

        $chosen = DB::table('branch_products')
            ->whereIn('branch_id', $branchIds)
            ->get(['branch_id', 'product_id'])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('branch_id')->all());

        $sectorProducts = $sectors->isEmpty() ? collect() : Product::query()
            ->active()
            ->visibleTo($client)
            ->whereIn('sector_id', $sector ? [$sector->id] : $sectors->pluck('id'))
            ->with('sector:id,key,name')
            ->get();

        $products = $sectorProducts
            // Searched in PHP: names are translatable JSON, and one sector holds at most a few hundred products.
            ->when($filters['q'] ?? null, fn ($products, string $search) => $products->filter(
                fn (Product $product): bool => collect($product->getTranslations('name'))->contains(fn (string $name): bool => mb_stripos($name, $search) !== false),
            ))
            ->sortBy(fn (Product $product): string => ($sector ? '' : $product->sector->name.'|').$product->name)
            ->values();
        $sectorCounts = $this->countsBySector($branchIds);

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
            'sectorCounts' => $sectorCounts,
            'allCounts' => [
                'chosen' => $sectors->sum(fn (Sector $item): int => $sectorCounts[$item->id] ?? 0),
                'total' => $sectors->sum('products_count'),
            ],
            'addableSectors' => $this->portal->user()->isOwner() && $branch !== null ? $sectorService->grantable($client) : collect(),
            'sectorSources' => $client->extraSectors()->get()->mapWithKeys(fn (Sector $extra): array => [$extra->id => $extra->pivot->source instanceof \BackedEnum ? $extra->pivot->source->value : (string) $extra->pivot->source])->all(),
            'branchProducts' => $counts->products()->groupBy(fn (Product $product): string => (string) $product->sector?->name)->sortKeys(),
        ]);
    }

    /**
     * Replaces the open branch's products of one sector (or of every allowed sector, «كل قطاعاتي») with the ticked ones.
     */
    public function update(Request $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $client = $this->portal->user()->client;

        $key = $request->string('sector')->value();
        $sector = $key === self::ALL_SECTORS ? null : $client->allowedSectors()->where('key', $key)->firstOrFail();
        $allowedIds = Product::query()->active()->visibleTo($client)
            ->whereIn('sector_id', $sector ? [$sector->id] : $client->allowedSectors()->pluck('id'))
            ->pluck('id');

        $validated = $request->validate([
            'products' => ['array', 'max:1000'],
            'products.*' => ['integer', Rule::in($allowedIds->all())],
        ]);

        $this->syncSector($branch, $allowedIds->all(), array_map('intval', $validated['products'] ?? []));

        return redirect()->route('portal.products.index', $sector ? ['sector' => $sector->key] : [])
            ->with('status', __('products.flash.saved', ['branch' => $branch->name]));
    }

    /**
     * Searches every SAFORA sector (the add-sector dialog and the check before a product request).
     */
    public function catalog(Request $request, ProductCatalog $catalog): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.ProductCatalog::MAX_RESULTS],
        ]);

        return response()->json([
            'results' => $catalog->search($this->portal->user()->client, $this->portal->currentBranch(), $data['q'], (int) ($data['limit'] ?? 8)),
        ]);
    }

    /**
     * Takes a catalogue product into the open branch in one step: an owner adds its sector to the
     * account first when it is not allowed yet (instantly, like «إضافة قطاع»).
     */
    public function adopt(Request $request, ClientSectorService $sectorService): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $user = $this->portal->user();
        $client = $user->client;

        $product = Product::query()
            ->active()
            ->visibleTo($client)
            ->where('code', $request->string('product')->value())
            ->whereHas('sector', fn (Builder $sector) => $sector->where('active', true))
            ->with('sector')
            ->firstOrFail();

        $sectorAdded = false;

        if (! $client->allowedSectors()->whereKey($product->sector_id)->exists()) {
            abort_unless($user->isOwner(), 403);
            abort_if($sectorService->addByClient($client, [$product->sector], $user) === [], 404);
            $sectorAdded = true;
        }

        $branch->products()->syncWithoutDetaching([$product->id]);

        return redirect()->route('portal.products.index', ['sector' => $product->sector->key])
            ->with('status', $sectorAdded
                ? __('products.flash.adopted_with_sector', ['name' => $product->name, 'sector' => $product->sector->name, 'branch' => $branch->name])
                : __('products.flash.adopted', ['name' => $product->name, 'branch' => $branch->name]));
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
