<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProcessFlowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A branch's process flow for one product (one per branch and product): its ordered steps, the
 * hazard analysis carried out on them, and its on-site verification (Codex step 5). Changing a step
 * clears the verification; each verification raises the version.
 */
#[Fillable(['client_id', 'branch_id', 'product_id', 'version', 'verified_at', 'verified_by', 'verification_note'])]
class ProcessFlow extends Model
{
    /** @use HasFactory<ProcessFlowFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function verify(ClientUser $user, ?string $note = null): void
    {
        $this->update([
            'version' => $this->version + 1,
            'verified_at' => now(),
            'verified_by' => $user->id,
            'verification_note' => $note,
        ]);
    }

    /**
     * The flow no longer matches what was verified on site.
     */
    public function clearVerification(): void
    {
        if ($this->isVerified()) {
            $this->update(['verified_at' => null, 'verified_by' => null, 'verification_note' => null]);
        }
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'verified_by');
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
     * @return HasMany<ProcessStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ProcessStep::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<HazardAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(HazardAnalysis::class);
    }
}
