<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HaccpTeamRole;
use Database\Factories\HaccpTeamMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member of a branch's HACCP team, optionally linked to the company portal account they use.
 */
#[Fillable([
    'client_id', 'branch_id', 'client_user_id', 'name', 'role', 'job_title', 'qualification', 'responsibilities',
    'backup_member_id', 'evidence', 'appointed_on', 'training_expires_on',
])]
class HaccpTeamMember extends Model
{
    /** @use HasFactory<HaccpTeamMemberFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => HaccpTeamRole::class,
            'appointed_on' => 'date',
            'training_expires_on' => 'date',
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
     * @return BelongsTo<ClientUser, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'client_user_id');
    }

    /**
     * @return BelongsTo<HaccpTeamMember, $this>
     */
    public function backup(): BelongsTo
    {
        return $this->belongsTo(self::class, 'backup_member_id');
    }

    public function isLeader(): bool
    {
        return $this->role === HaccpTeamRole::Leader;
    }

    public function trainingExpired(): bool
    {
        return $this->training_expires_on !== null && $this->training_expires_on->isBefore(today());
    }
}
