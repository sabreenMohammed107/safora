<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch's own traceability & recall file for a product: notes and the rows of TR-F01 … TR-F11
 * (`records`: tab key → list of rows), saved on the branch's first change. Deleting it restores SAFORA's
 * file. Read and written through App\Services\Haccp\ProductTraceDocument.
 *
 * @property array<string, list<array<string, string>>> $records
 */
#[Fillable(['client_id', 'branch_id', 'product_id', 'notes', 'records', 'updated_by'])]
class BranchTraceFile extends Model
{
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
     * @return BelongsTo<ClientUser, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'updated_by');
    }
}
