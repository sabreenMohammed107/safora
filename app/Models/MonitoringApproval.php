<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MonitoringApproval as ApprovalMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manager's sign-off of one branch's monitoring records for a day or a week, with the numbers they saw.
 * Signed-off records are locked: a later change needs a reason and is kept in the reading's corrections.
 */
#[Fillable(['client_id', 'branch_id', 'period', 'starts_on', 'ends_on', 'summary', 'note', 'approved_by', 'approved_at'])]
class MonitoringApproval extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => ApprovalMode::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'summary' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'approved_by');
    }
}
