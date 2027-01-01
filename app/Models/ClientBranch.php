<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasEnglishText;
use Database\Factories\ClientBranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A client site. Branch-level data (products, links, records, form headers) hangs off this model.
 */
#[Fillable(['client_id', 'code', 'name', 'name_en', 'city', 'city_en', 'address', 'address_en', 'manager', 'manager_en', 'phone', 'active', 'monitoring_rounds', 'monitoring_late_minutes', 'monitoring_officer_id'])]
class ClientBranch extends Model
{
    /** @use HasFactory<ClientBranchFactory> */
    use HasEnglishText, HasFactory;

    /** Typed in one language, with an English version in `{field}_en` (HasEnglishText). */
    public const array ENGLISH_TEXT = ['name', 'city', 'address', 'manager'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'monitoring_rounds' => 'array',
            'monitoring_late_minutes' => 'integer',
            'monitoring_officer_id' => 'integer',
        ];
    }

    /**
     * The branch's default quality officer for the monitoring rounds.
     *
     * @return BelongsTo<ClientUser, $this>
     */
    public function monitoringOfficer(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'monitoring_officer_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<ClientUser, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(ClientUser::class, 'branch_id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'branch_products', 'branch_id')->withTimestamps();
    }

    /**
     * @return HasMany<HaccpBranchLink, $this>
     */
    public function haccpLinks(): HasMany
    {
        return $this->hasMany(HaccpBranchLink::class, 'branch_id');
    }

    /**
     * The branch's customised copies of its products' HACCP plans.
     *
     * @return HasMany<BranchProductPlan, $this>
     */
    public function productPlans(): HasMany
    {
        return $this->hasMany(BranchProductPlan::class, 'branch_id');
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
