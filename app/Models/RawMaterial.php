<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Allergen;
use App\Models\Concerns\HasClientCode;
use Database\Factories\RawMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A raw material or ingredient of the company (RM-001…), with the allergens it carries. Product
 * descriptions list the materials a product is made of and derive its allergens from them.
 */
#[Fillable(['client_id', 'code', 'name', 'supplier', 'origin', 'allergens', 'storage_conditions', 'specification', 'active'])]
class RawMaterial extends Model
{
    /** @use HasFactory<RawMaterialFactory> */
    use HasClientCode, HasFactory, SoftDeletes;

    public const string CODE_PREFIX = 'RM-';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'allergens' => AsEnumCollection::of(Allergen::class),
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsToMany<ProductDescription, $this>
     */
    public function productDescriptions(): BelongsToMany
    {
        return $this->belongsToMany(ProductDescription::class)->withPivot(['percentage', 'sort_order']);
    }
}
