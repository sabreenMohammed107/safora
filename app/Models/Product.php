<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'batch_code', 'sector_id', 'storage_type_id', 'client_id', 'name', 'activity', 'recall_example', 'active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name', 'activity', 'recall_example'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Sector, $this>
     */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * @return BelongsTo<StorageType, $this>
     */
    public function storageType(): BelongsTo
    {
        return $this->belongsTo(StorageType::class);
    }

    /**
     * The product's own process stages, in order — they draw its flow diagram (a product is a HACCP plan).
     *
     * @return HasMany<ProductStage, $this>
     */
    public function stages(): HasMany
    {
        return $this->hasMany(ProductStage::class)->orderBy('sequence')->orderBy('id');
    }

    /**
     * The next free catalogue product code, e.g. PRD-0361 (call inside a transaction that locks the products).
     */
    public static function nextCatalogueCode(): string
    {
        $highest = static::query()->where('code', 'like', 'PRD-%')->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('PRD-%04d', $highest + 1);
    }

    /**
     * The next free stage code of this product, e.g. P001-S12 for PRD-0001.
     */
    public function nextStageCode(): string
    {
        $prefix = 'P'.str_pad((string) (int) substr($this->code, 4), 3, '0', STR_PAD_LEFT).'-S';

        $highest = ProductStage::query()
            ->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return sprintf('%s%02d', $prefix, $highest + 1);
    }

    /**
     * Renumber the stages 1…n in the given order (default: their current order) and point each one at
     * the stage after it.
     *
     * @param  list<int>|null  $orderedIds
     */
    public function resequenceStages(?array $orderedIds = null): void
    {
        $stages = $this->stages()->get();

        if ($orderedIds !== null) {
            $stages = $stages->sortBy(fn (ProductStage $stage): int => (int) array_search($stage->id, $orderedIds, true));
        }

        $stages = $stages->values();

        foreach ($stages as $index => $stage) {
            $stage->sequence = $index + 1;
            $stage->next_stage_id = $stages->get($index + 1)?->id;
            $stage->save();
        }
    }

    /**
     * The client a private product was approved for (null: in the shared catalog).
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * The plan-only fields of this product's HACCP plan (document control, description, edited recipe).
     *
     * @return HasOne<ProductPlanDetail, $this>
     */
    public function planDetail(): HasOne
    {
        return $this->hasOne(ProductPlanDetail::class);
    }

    /**
     * This product's saved traceability & recall file (none: generated from the template).
     *
     * @return HasOne<ProductTraceFile, $this>
     */
    public function traceFile(): HasOne
    {
        return $this->hasOne(ProductTraceFile::class);
    }

    /**
     * Hazard associations written for this product only (its sector's general ones live on the sector).
     *
     * @return HasMany<HazardAssociation, $this>
     */
    public function hazardAssociations(): HasMany
    {
        return $this->hasMany(HazardAssociation::class);
    }

    /**
     * Catalog products plus the client's own private products.
     */
    #[Scope]
    protected function visibleTo(Builder $query, Client $client): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $client->id));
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

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
