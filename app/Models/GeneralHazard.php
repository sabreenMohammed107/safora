<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use Database\Factories\GeneralHazardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Translatable\HasTranslations;

/**
 * A general hazard of the process library (LH-01 "pathogens in raw materials"…), written in plain words
 * for product stages. Each one points at the specific hazards of the Saudi register (HZ-…) it covers.
 * A null group means the hazard spans more than one group.
 */
#[Fillable(['code', 'group', 'name', 'active'])]
class GeneralHazard extends Model
{
    /** @use HasFactory<GeneralHazardFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'group' => HazardGroup::class,
            'active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * The specific hazards of the Saudi register this general hazard covers.
     *
     * @return BelongsToMany<Hazard, $this>
     */
    public function saudiHazards(): BelongsToMany
    {
        return $this->belongsToMany(Hazard::class, 'general_hazard_hazard')->orderBy('code');
    }

    /**
     * @return HasMany<StageHazard, $this>
     */
    public function stageHazards(): HasMany
    {
        return $this->hasMany(StageHazard::class);
    }

    /**
     * Where this hazard is expected, highest severity × likelihood first (limit it when eager loading).
     *
     * @return HasMany<StageHazard, $this>
     */
    public function riskiestStageHazards(): HasMany
    {
        // `score` is the indexed generated column severity × likelihood (unrated hazards sort last).
        return $this->hasMany(StageHazard::class)
            ->orderByDesc('score')
            ->orderBy('id');
    }

    /**
     * The $limit riskiest stage hazards of each general hazard, with their stage and product, set as the
     * riskiestStageHazards relation. Ranked on the (general_hazard_id, score, id) index alone, then only
     * the winners are loaded: an eager limit() would rank every full row (JSON columns included).
     *
     * @param  EloquentCollection<int, self>  $hazards
     */
    public static function loadRiskiestStageHazards(EloquentCollection $hazards, int $limit): void
    {
        if ($hazards->isEmpty()) {
            return;
        }

        $ranked = StageHazard::query()
            ->select(['id', 'general_hazard_id'])
            ->selectRaw('row_number() over (partition by general_hazard_id order by score desc, id asc) as position')
            ->whereIn('general_hazard_id', $hazards->modelKeys());

        $ids = DB::query()->fromSub($ranked, 'ranked')->where('position', '<=', $limit)->pluck('id');

        $top = StageHazard::query()
            ->whereKey($ids)
            ->with('stage.product')
            ->orderByDesc('score')
            ->orderBy('id')
            ->get()
            ->groupBy('general_hazard_id');

        $hazards->each(fn (self $hazard) => $hazard->setRelation('riskiestStageHazards', $top->get($hazard->id, new EloquentCollection)));
    }

    /**
     * How each hazard is used across product stages: counts, S and L ranges, top score and class split.
     *
     * @param  list<int>  $hazardIds
     * @return Collection<int, array{stages: int, products: int, severity_min: ?int, severity_max: ?int, likelihood_min: ?int, likelihood_max: ?int, top_score: ?int, classes: array<string, int>}>
     */
    public static function usageSummaries(array $hazardIds): Collection
    {
        return StageHazard::query()
            ->join('product_stages', 'product_stages.id', '=', 'stage_hazards.stage_id')
            ->whereIn('stage_hazards.general_hazard_id', $hazardIds)
            ->groupBy('stage_hazards.general_hazard_id')
            ->selectRaw('stage_hazards.general_hazard_id as hazard_id, count(*) as stages, count(distinct product_stages.product_id) as products')
            ->selectRaw('min(severity) as severity_min, max(severity) as severity_max, min(likelihood) as likelihood_min, max(likelihood) as likelihood_max')
            ->selectRaw('max(severity * likelihood) as top_score')
            ->selectRaw("sum(case when plan_class = 'CCP' then 1 else 0 end) as ccp, sum(case when plan_class = 'OPRP' then 1 else 0 end) as oprp, sum(case when plan_class = 'PRP' then 1 else 0 end) as prp")
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->hazard_id => [
                'stages' => (int) $row->stages,
                'products' => (int) $row->products,
                'severity_min' => self::nullableInt($row->severity_min),
                'severity_max' => self::nullableInt($row->severity_max),
                'likelihood_min' => self::nullableInt($row->likelihood_min),
                'likelihood_max' => self::nullableInt($row->likelihood_max),
                'top_score' => self::nullableInt($row->top_score),
                'classes' => [
                    StageHazardClass::Ccp->value => (int) $row->ccp,
                    StageHazardClass::Oprp->value => (int) $row->oprp,
                    StageHazardClass::Prp->value => (int) $row->prp,
                ],
            ]]);
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    public function groupLabel(): string
    {
        return $this->group?->label() ?? __('reference.hazards.mixed_group');
    }

    /**
     * Code or name (either language) contains the term.
     */
    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $inner) => $inner->where('code', 'like', $like)
            ->orWhere('name->ar', 'like', $like)
            ->orWhere('name->en', 'like', $like));
    }

    /**
     * The next free code, e.g. LH-47.
     */
    public static function nextCode(): string
    {
        $highest = static::query()->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 3))
            ->max() ?? 0;

        return sprintf('LH-%02d', $highest + 1);
    }
}
