<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BranchProductPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch's customised copy of a product's HACCP plan, made on its first edit. `data` is the plan
 * slice (see App\Services\Haccp\PlanSlice); `base_signature` fingerprints the SAFORA plan it was copied
 * from. Read and written through App\Services\Haccp\ProductPlans.
 *
 * @property array{stages: list<array<string, mixed>>, hazards: list<array<string, mixed>>, limits: list<array<string, mixed>>} $data
 */
#[Fillable(['client_id', 'branch_id', 'product_id', 'data', 'base_signature', 'updated_by'])]
class BranchProductPlan extends Model
{
    /** @use HasFactory<BranchProductPlanFactory> */
    use HasFactory;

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
