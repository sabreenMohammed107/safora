<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProductPlanDetailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The plan-only fields of a product's HACCP plan: document control, the product-description items
 * (`description`: item → value, `extra_rows`: added items) and the raw-material recipe when it was edited
 * (null = the suggested recipe from the raw-material library).
 */
#[Fillable(['product_id', 'version', 'issue_date', 'review_cycle', 'scope', 'doc_status', 'description', 'extra_rows', 'raw_materials'])]
class ProductPlanDetail extends Model
{
    /** @use HasFactory<ProductPlanDetailFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description' => 'array',
            'extra_rows' => 'array',
            'raw_materials' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
