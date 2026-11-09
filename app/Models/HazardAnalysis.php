<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HazardAnalysisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a branch's hazard analysis: a hazard at a step of the product's process flow (no step =
 * the whole process), scored severity × likelihood and classified CCP / OPRP / PRP by the HACCP team.
 * `score` is kept in step with the two ratings on every save.
 */
#[Fillable([
    'client_id', 'branch_id', 'process_flow_id', 'process_step_id', 'hazard_id', 'hazard_association_id',
    'severity', 'likelihood', 'control_measures', 'decision', 'decision_answers', 'justification', 'created_by', 'updated_by',
])]
class HazardAnalysis extends Model
{
    /** @use HasFactory<HazardAnalysisFactory> */
    use HasFactory;

    protected $table = 'hazard_analyses';

    protected static function booted(): void
    {
        static::saving(function (HazardAnalysis $analysis): void {
            $analysis->score = self::riskScore($analysis->severity, $analysis->likelihood);
        });
    }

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
            'score' => 'integer',
            'decision_answers' => 'array',
        ];
    }

    /**
     * Severity × likelihood, or null until both are rated.
     */
    public static function riskScore(?int $severity, ?int $likelihood): ?int
    {
        return $severity !== null && $likelihood !== null ? $severity * $likelihood : null;
    }

    public function isSignificant(): bool
    {
        return ($this->score ?? 0) >= HaccpControlPoint::SIGNIFICANT_SCORE;
    }

    /**
     * The decision the plan uses: the team's (or the decision tree's), and PRP for a rated hazard below
     * the significance threshold that nobody classified.
     */
    public function effectiveDecision(): ?string
    {
        return $this->decision ?? ($this->score !== null && ! $this->isSignificant() ? 'PRP' : null);
    }

    /**
     * Whether the plan needs a control plan for this hazard.
     */
    public function needsControl(): bool
    {
        return in_array($this->effectiveDecision(), ['CCP', 'OPRP'], true);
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
     * @return BelongsTo<ProcessFlow, $this>
     */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(ProcessFlow::class, 'process_flow_id');
    }

    /**
     * @return BelongsTo<ProcessStep, $this>
     */
    public function step(): BelongsTo
    {
        return $this->belongsTo(ProcessStep::class, 'process_step_id');
    }

    /**
     * The hazard, even after it was removed from the library.
     *
     * @return BelongsTo<Hazard, $this>
     */
    public function hazard(): BelongsTo
    {
        return $this->belongsTo(Hazard::class)->withTrashed();
    }

    /**
     * @return BelongsTo<HazardAssociation, $this>
     */
    public function association(): BelongsTo
    {
        return $this->belongsTo(HazardAssociation::class, 'hazard_association_id');
    }
}
