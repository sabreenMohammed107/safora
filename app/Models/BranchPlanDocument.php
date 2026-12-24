<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch's own copy of a product's HACCP plan document («بيانات الخطة»): document control, product
 * description, raw materials and the site tables (team, PRP matrix, verification) completed with the
 * facility's data. Saved on the branch's first change; deleting it restores SAFORA's document. The stages,
 * hazards and limits are not here: they are the branch's plan (BranchProductPlan). Read and written through
 * App\Services\Haccp\BranchPlanDocuments.
 *
 * @property array<string, mixed> $data
 */
#[Fillable(['client_id', 'branch_id', 'product_id', 'data', 'base_signature', 'updated_by'])]
class BranchPlanDocument extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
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
