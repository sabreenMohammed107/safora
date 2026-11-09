<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PackagingType;
use App\Models\Concerns\HasClientCode;
use Database\Factories\PackagingMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A packaging material of the company (PK-001…): what it is made of, whether it touches the food, and
 * how it closes. Product descriptions list the packaging a product is filled into.
 */
#[Fillable(['client_id', 'code', 'name', 'material_type', 'food_contact', 'closure_system', 'supplier', 'specification', 'active'])]
class PackagingMaterial extends Model
{
    /** @use HasFactory<PackagingMaterialFactory> */
    use HasClientCode, HasFactory, SoftDeletes;

    public const string CODE_PREFIX = 'PK-';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'material_type' => PackagingType::class,
            'food_contact' => 'boolean',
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
        return $this->belongsToMany(ProductDescription::class);
    }
}
