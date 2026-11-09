<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Allergen;
use Database\Factories\ProductDescriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * A branch's description of one product (HACCP step 2): safety characteristics, shelf life, storage,
 * intended use, distribution and labelling, its raw materials (optional share in %) and its packaging.
 * The product's allergens are not typed here — they come from its raw materials.
 */
#[Fillable([
    'client_id', 'branch_id', 'product_id', 'ph', 'water_activity', 'moisture', 'processing', 'shelf_life',
    'storage_conditions', 'intended_use', 'target_consumers', 'distribution', 'labelling', 'version', 'updated_by',
])]
class ProductDescription extends Model
{
    /** @use HasFactory<ProductDescriptionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ph' => 'float',
            'water_activity' => 'float',
            'moisture' => 'float',
            'version' => 'integer',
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
     * @return BelongsTo<ClientBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The composition, in recipe order — including materials since removed from the library.
     *
     * @return BelongsToMany<RawMaterial, $this>
     */
    public function rawMaterials(): BelongsToMany
    {
        return $this->belongsToMany(RawMaterial::class)
            ->withTrashed()
            ->withPivot(['percentage', 'sort_order'])
            ->orderByPivot('sort_order');
    }

    /**
     * @return BelongsToMany<PackagingMaterial, $this>
     */
    public function packagingMaterials(): BelongsToMany
    {
        return $this->belongsToMany(PackagingMaterial::class)->withTrashed();
    }

    /**
     * Every allergen carried by the product's raw materials, in the order of the Allergen list.
     *
     * @return Collection<int, Allergen>
     */
    public function allergens(): Collection
    {
        $present = $this->rawMaterials->flatMap(fn (RawMaterial $material) => $material->allergens)->unique()->all();

        return collect(Allergen::cases())->filter(fn (Allergen $allergen): bool => in_array($allergen, $present, true))->values();
    }
}
