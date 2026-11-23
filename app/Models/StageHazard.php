<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StageHazardClass;
use Database\Factories\StageHazardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * A general hazard expected at a product stage, with its default severity × likelihood, its control
 * measure and how it is controlled (CCP, OPRP or PRP).
 */
#[Fillable(['stage_id', 'general_hazard_id', 'severity', 'likelihood', 'control_measure', 'plan_class', 'justification', 'ccp_candidate'])]
class StageHazard extends Model
{
    /** @use HasFactory<StageHazardFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['control_measure', 'justification'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => 'integer',
            'likelihood' => 'integer',
            'plan_class' => StageHazardClass::class,
            'ccp_candidate' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ProductStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProductStage::class, 'stage_id');
    }

    /**
     * @return BelongsTo<GeneralHazard, $this>
     */
    public function generalHazard(): BelongsTo
    {
        return $this->belongsTo(GeneralHazard::class);
    }

    /**
     * The critical (or operational) limit options for this hazard at this stage.
     *
     * @return HasMany<StageCriticalLimit, $this>
     */
    public function criticalLimits(): HasMany
    {
        return $this->hasMany(StageCriticalLimit::class)->orderBy('card')->orderBy('option_no');
    }

    /**
     * Severity × likelihood, or null while either is missing.
     */
    public function score(): ?int
    {
        return $this->severity !== null && $this->likelihood !== null ? $this->severity * $this->likelihood : null;
    }

    /**
     * Tailwind classes for a S×L badge: rose from 12, amber from the significance threshold, else emerald.
     */
    public static function scoreBadgeClasses(?int $score): string
    {
        return match (true) {
            $score === null => 'bg-canvas text-ink/50',
            $score >= 12 => 'bg-rose-soft text-rose-deep',
            $score >= HaccpControlPoint::SIGNIFICANT_SCORE => 'bg-amber-soft text-amber-deep',
            default => 'bg-emerald-soft text-emerald-deep',
        };
    }
}
