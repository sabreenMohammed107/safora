<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CcpReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A monitoring reading of a CCP / OPRP. `within_limit` is computed from the linked library limit when
 * the limit can be checked automatically (null otherwise); a reading outside the limit must carry the
 * corrective action taken.
 */
#[Fillable(['client_id', 'branch_id', 'haccp_plan_control_id', 'value', 'observation', 'within_limit', 'corrective_action', 'recorded_at', 'recorded_by'])]
class CcpReading extends Model
{
    /** @use HasFactory<CcpReadingFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'float',
            'within_limit' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<HaccpPlanControl, $this>
     */
    public function control(): BelongsTo
    {
        return $this->belongsTo(HaccpPlanControl::class, 'haccp_plan_control_id');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'recorded_by');
    }
}
