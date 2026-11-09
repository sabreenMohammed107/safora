<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HazardAssociationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * A hazard expected in a sector — optionally only for one catalog product and/or one process step type
 * (null step type = the whole process) — with the default S × L and typical controls a branch's hazard
 * analysis starts from. default_score is kept in step with the two defaults on every save.
 */
#[Fillable(['hazard_id', 'sector_id', 'product_id', 'step_type_id', 'default_severity', 'default_likelihood', 'typical_controls', 'reference'])]
class HazardAssociation extends Model
{
    /** @use HasFactory<HazardAssociationFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['typical_controls'];

    protected static function booted(): void
    {
        static::saving(function (HazardAssociation $association): void {
            $association->default_score = HazardAnalysis::riskScore($association->default_severity, $association->default_likelihood);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_severity' => 'integer',
            'default_likelihood' => 'integer',
            'default_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Hazard, $this>
     */
    public function hazard(): BelongsTo
    {
        return $this->belongsTo(Hazard::class);
    }

    /**
     * @return BelongsTo<Sector, $this>
     */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProcessStepType, $this>
     */
    public function stepType(): BelongsTo
    {
        return $this->belongsTo(ProcessStepType::class, 'step_type_id');
    }

    public function isProductSpecific(): bool
    {
        return $this->product_id !== null;
    }

    /**
     * Associations that apply to a product: its sector's, either for every product or for this one.
     */
    #[Scope]
    protected function applicableTo(Builder $query, Product $product): Builder
    {
        return $query->where('sector_id', $product->sector_id)
            ->where(fn (Builder $inner) => $inner->whereNull('product_id')->orWhere('product_id', $product->id));
    }
}
