<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProductTraceFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product's saved traceability & recall file: notes and the rows of TR-F01 … TR-F11 (`records`: tab key →
 * list of rows). Deleting it restores the file generated from the template and the product's data.
 */
#[Fillable(['product_id', 'notes', 'records'])]
class ProductTraceFile extends Model
{
    /** @use HasFactory<ProductTraceFileFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'records' => 'array',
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
