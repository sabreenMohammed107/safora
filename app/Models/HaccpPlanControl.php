<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HaccpPlanControlFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The control plan of one CCP / OPRP hazard of a HACCP plan (Codex principles 3–7): its critical
 * limit (from the library, or typed), monitoring (what, how, how often, who), corrective action,
 * verification and records.
 */
#[Fillable([
    'haccp_plan_id', 'hazard_analysis_id', 'critical_limit_id', 'limit_text', 'monitoring_what', 'monitoring_how',
    'monitoring_frequency', 'responsible_member_id', 'corrective_action', 'verification', 'records',
])]
class HaccpPlanControl extends Model
{
    /** @use HasFactory<HaccpPlanControlFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<HaccpPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(HaccpPlan::class, 'haccp_plan_id');
    }

    /**
     * @return BelongsTo<HazardAnalysis, $this>
     */
    public function analysis(): BelongsTo
    {
        return $this->belongsTo(HazardAnalysis::class, 'hazard_analysis_id');
    }

    /**
     * The library limit, even after it was removed from the library.
     *
     * @return BelongsTo<HaccpCriticalLimit, $this>
     */
    public function criticalLimit(): BelongsTo
    {
        return $this->belongsTo(HaccpCriticalLimit::class, 'critical_limit_id')->withTrashed();
    }

    /**
     * @return BelongsTo<HaccpTeamMember, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(HaccpTeamMember::class, 'responsible_member_id');
    }

    /**
     * @return HasMany<CcpReading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(CcpReading::class);
    }

    /**
     * The limit as shown in the plan: the typed text, else the library limit's expression.
     */
    public function limitDisplay(): ?string
    {
        return $this->limit_text ?: $this->criticalLimit?->expression();
    }

    public function hasLimit(): bool
    {
        return $this->critical_limit_id !== null || filled($this->limit_text);
    }

    public function hasMonitoring(): bool
    {
        return filled($this->monitoring_what) && filled($this->monitoring_how) && filled($this->monitoring_frequency);
    }

    public function hasCorrectiveAction(): bool
    {
        return filled($this->corrective_action);
    }

    public function hasVerification(): bool
    {
        return filled($this->verification);
    }

    public function hasRecords(): bool
    {
        return filled($this->records);
    }
}
