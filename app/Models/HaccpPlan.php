<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HaccpPlanStatus;
use Database\Factories\HaccpPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A branch's HACCP plan for one product. Its content is not copied: it is read live from the branch's
 * HACCP team, the product description, the process flow and the hazard analysis of that product, plus
 * the control plan of each CCP / OPRP (HaccpPlanControl). Approval records who and when and raises the
 * version; HaccpPlanBuilder tells whether anything changed since.
 */
#[Fillable(['client_id', 'branch_id', 'product_id', 'status', 'version', 'scope', 'approved_by', 'approved_at', 'approval_note', 'review_due_on'])]
class HaccpPlan extends Model
{
    /** @use HasFactory<HaccpPlanFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => HaccpPlanStatus::class,
            'version' => 'integer',
            'approved_at' => 'datetime',
            'review_due_on' => 'date',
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
     * @return BelongsTo<ClientUser, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'approved_by');
    }

    /**
     * @return HasMany<HaccpPlanControl, $this>
     */
    public function controls(): HasMany
    {
        return $this->hasMany(HaccpPlanControl::class);
    }

    public function isApproved(): bool
    {
        return $this->status === HaccpPlanStatus::Approved;
    }

    /**
     * The product's process flow in this branch, if drawn.
     */
    public function flow(): ?ProcessFlow
    {
        return ProcessFlow::query()->where('branch_id', $this->branch_id)->where('product_id', $this->product_id)->first();
    }

    /**
     * The product's description in this branch, if written.
     */
    public function description(): ?ProductDescription
    {
        return ProductDescription::query()->where('branch_id', $this->branch_id)->where('product_id', $this->product_id)->first();
    }
}
