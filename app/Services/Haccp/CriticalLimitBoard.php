<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\Product;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The critical-limits board (9_CriticalLimits.html): every product's stage limits grouped by sector and
 * product, filtered in SQL. A limit "has a value" when it has a number, a validated process or a text;
 * the empty option-0 rows are stages without a number (the factory sets it by a study).
 *
 * @phpstan-type Filters array{sector: string, q: string, class: string, temp: bool, blank: bool}
 */
final class CriticalLimitBoard
{
    public const string ALL = 'all';

    /**
     * Limits joined to their stage hazard, stage and product, filtered.
     *
     * @param  Filters  $filters
     * @return Builder<StageCriticalLimit>
     */
    public function query(array $filters, bool $withOtherFilters = true): Builder
    {
        $query = StageCriticalLimit::query()
            ->join('stage_hazards as sh', 'sh.id', '=', 'stage_critical_limits.stage_hazard_id')
            ->join('product_stages as ps', 'ps.id', '=', 'sh.stage_id')
            ->join('products as p', 'p.id', '=', 'ps.product_id')
            ->join('general_hazards as gh', 'gh.id', '=', 'sh.general_hazard_id')
            ->whereNull('p.client_id')
            ->when(! $filters['blank'], fn (Builder $query) => $this->valued($query));

        if (! $withOtherFilters) {
            return $query;
        }

        return $query
            ->when($filters['sector'] !== self::ALL, fn (Builder $query) => $query->where('p.sector_id', (int) $filters['sector']))
            ->when($filters['temp'], fn (Builder $query) => $query->where('stage_critical_limits.unit', '°C'))
            ->when($filters['class'] !== self::ALL, fn (Builder $query) => $query->whereRaw('coalesce(stage_critical_limits.control_class, sh.plan_class) = ?', [$filters['class']]))
            ->when($filters['q'] !== '', fn (Builder $query) => $this->search($query, $filters['q']));
    }

    /**
     * @param  Filters  $filters
     * @return array{products: int, shown: int, ccp: int, temp: int}
     */
    public function stats(array $filters): array
    {
        $row = $this->query($filters)->toBase()
            ->selectRaw('count(distinct p.id) as products, count(*) as shown')
            ->selectRaw("sum(case when coalesce(stage_critical_limits.control_class, sh.plan_class) = 'CCP' then 1 else 0 end) as ccp")
            ->selectRaw("sum(case when stage_critical_limits.unit = '°C' then 1 else 0 end) as temp")
            ->first();

        return ['products' => (int) $row->products, 'shown' => (int) $row->shown, 'ccp' => (int) $row->ccp, 'temp' => (int) $row->temp];
    }

    /**
     * How many limits have a value, and how many stages have none.
     *
     * @return array{valued: int, blank: int}
     */
    public function totals(): array
    {
        $all = StageCriticalLimit::query()->count();
        $valued = $this->valued(StageCriticalLimit::query())->count();

        return ['valued' => $valued, 'blank' => $all - $valued];
    }

    /**
     * Sectors with their limit and temperature-limit counts, most temperature limits first; "all" on top.
     *
     * @param  Filters  $filters
     * @return list<array{key: string, code: string, name_ar: string, name_en: string, count: int, temp: int}>
     */
    public function sectors(array $filters): array
    {
        $counts = $this->query($filters, false)->toBase()
            ->selectRaw('p.sector_id as sector_id, count(*) as total')
            ->selectRaw("sum(case when stage_critical_limits.unit = '°C' then 1 else 0 end) as temp")
            ->groupBy('p.sector_id')
            ->get()
            ->keyBy('sector_id');

        $list = Sector::query()->orderBy('key')->get()->map(fn (Sector $sector): array => [
            'key' => (string) $sector->id,
            'code' => $sector->key,
            'name_ar' => $sector->getTranslation('name', 'ar'),
            'name_en' => $sector->getTranslation('name', 'en', false),
            'name' => $sector->name,
            'count' => (int) ($counts[$sector->id]->total ?? 0),
            'temp' => (int) ($counts[$sector->id]->temp ?? 0),
        ])->sort(fn (array $a, array $b): int => [$b['temp'], $b['count'], $a['code']] <=> [$a['temp'], $a['count'], $b['code']])->values();

        return [
            ['key' => self::ALL, 'code' => '', 'name_ar' => __('critical_limits.all_sectors'), 'name_en' => '', 'name' => __('critical_limits.all_sectors'),
                'count' => (int) $list->sum('count'), 'temp' => (int) $list->sum('temp')],
            ...$list->all(),
        ];
    }

    /**
     * $limit products matching the filters (after the first $offset), each with its matching limits in stage order.
     *
     * @param  Filters  $filters
     * @return Collection<int, array{product: Product, limits: EloquentCollection<int, StageCriticalLimit>, stages: int}>
     */
    public function products(array $filters, int $limit, int $offset = 0): Collection
    {
        $productIds = $this->query($filters)->toBase()
            ->select('p.id', 'p.code')->distinct()->orderBy('p.code')->offset($offset)->limit($limit)
            ->pluck('p.id');

        if ($productIds->isEmpty()) {
            return collect();
        }

        $limitIds = $this->query($filters)->whereIn('p.id', $productIds)->pluck('stage_critical_limits.id');

        $limits = StageCriticalLimit::query()
            ->whereKey($limitIds)
            ->with(['stageHazard.stage', 'stageHazard.generalHazard'])
            ->get();

        $alternatives = $this->valued(StageCriticalLimit::query())
            ->whereIn('card', $limits->pluck('card')->unique())
            ->orderBy('option_no')
            ->get(['id', 'card', 'option_no'])
            ->groupBy('card');

        foreach ($limits as $item) {
            $options = $alternatives->get($item->card, collect())->pluck('id')->values();
            $item->setAttribute('alt_count', $options->count());
            $item->setAttribute('alt_index', $options->search($item->id) === false ? 0 : $options->search($item->id) + 1);
        }

        $products = Product::query()->whereKey($productIds)->with('sector')->orderBy('code')->get();
        $byProduct = $limits->groupBy(fn (StageCriticalLimit $item): int => $item->stageHazard->stage->product_id);

        return $products->map(function (Product $product) use ($byProduct): array {
            $limits = $byProduct->get($product->id, new EloquentCollection)
                ->sortBy(fn (StageCriticalLimit $item): array => [$item->stageHazard->stage->sequence, $item->card, $item->option_no])
                ->values();

            return [
                'product' => $product,
                'limits' => $limits,
                'stages' => $limits->map(fn (StageCriticalLimit $item): int => $item->stageHazard->stage_id)->unique()->count(),
            ];
        });
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    private function valued(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->whereNotNull('stage_critical_limits.operator')
            ->orWhereNotNull('stage_critical_limits.target_value')
            ->orWhere(fn (Builder $text) => $text->whereNotNull('stage_critical_limits.limit_text')->where('stage_critical_limits.limit_text->ar', '<>', '')));
    }

    private function search(Builder $query, string $term): Builder
    {
        $like = '%'.$term.'%';

        return $query->where(fn (Builder $inner) => $inner
            ->where('stage_critical_limits.code', 'like', $like)
            ->orWhere('stage_critical_limits.option_label->ar', 'like', $like)
            ->orWhere('stage_critical_limits.limit_text->ar', 'like', $like)
            ->orWhere('p.code', 'like', $like)
            ->orWhere('p.name->ar', 'like', $like)
            ->orWhere('p.name->en', 'like', $like)
            ->orWhere('ps.code', 'like', $like)
            ->orWhere('ps.name->ar', 'like', $like)
            ->orWhere('gh.code', 'like', $like)
            ->orWhere('gh.name->ar', 'like', $like));
    }
}
