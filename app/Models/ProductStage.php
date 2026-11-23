<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProductStageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * One stage of a product's process (P001-S03 UV disinfection…), in order, with the stage that follows it.
 * The stages draw the product's flow diagram; a conditional stage applies only "when applicable".
 */
#[Fillable(['product_id', 'code', 'sequence', 'name', 'next_stage_id', 'is_conditional'])]
class ProductStage extends Model
{
    /** @use HasFactory<ProductStageFactory> */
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
            'sequence' => 'integer',
            'is_conditional' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductStage, $this>
     */
    public function nextStage(): BelongsTo
    {
        return $this->belongsTo(self::class, 'next_stage_id');
    }

    /**
     * @return HasMany<StageHazard, $this>
     */
    public function hazards(): HasMany
    {
        return $this->hasMany(StageHazard::class, 'stage_id');
    }
}
