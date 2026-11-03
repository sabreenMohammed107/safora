<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ControlClass;
use App\Enums\ProgramStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * A CCP / OPRP in the control point library (prototype 10_CCPLibrary.html). The limit itself is linked
 * from the critical limits library, never typed here. The hazard is scored severity × likelihood
 * (≥ 8 significant); the decision tree answers and the monitoring plan are kept with it.
 *
 * @property array<string, bool> $decision
 * @property array<string, array{ar: string, en: string}> $monitoring
 */
#[Fillable([
    'code', 'control_class', 'critical_limit_id', 'step', 'hazard_code', 'severity', 'likelihood',
    'decision', 'monitoring', 'flow_confirmed', 'limit_validated', 'status',
])]
class HaccpControlPoint extends Model
{
    use HasTranslations, SoftDeletes;

    /**
     * Decision tree questions (prototype TREE), answered yes/no.
     *
     * @var list<string>
     */
    public const array DECISION_KEYS = ['significant', 'available', 'designed', 'later'];

    /**
     * Monitoring plan fields, each bilingual.
     *
     * @var list<string>
     */
    public const array MONITORING_KEYS = ['monitorHow', 'frequency', 'responsible', 'correction', 'corrective', 'disposition', 'verification', 'revalidation'];

    public const int SIGNIFICANT_SCORE = 8;

    /** @var list<string> */
    public array $translatable = ['step'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'control_class' => ControlClass::class,
            'severity' => 'integer',
            'likelihood' => 'integer',
            'decision' => 'array',
            'monitoring' => 'array',
            'flow_confirmed' => 'boolean',
            'limit_validated' => 'boolean',
            'status' => ProgramStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @return BelongsTo<HaccpCriticalLimit, $this>
     */
    public function criticalLimit(): BelongsTo
    {
        return $this->belongsTo(HaccpCriticalLimit::class, 'critical_limit_id')->withTrashed();
    }

    public function riskScore(): ?int
    {
        return $this->severity && $this->likelihood ? $this->severity * $this->likelihood : null;
    }

    public function isSignificant(): bool
    {
        return ($this->riskScore() ?? 0) >= self::SIGNIFICANT_SCORE;
    }

    public static function nextCode(): string
    {
        $highest = static::withTrashed()->pluck('code')->map(fn (string $code): int => (int) substr($code, 3))->max() ?? 0;

        return sprintf('CP-%04d', $highest + 1);
    }
}
