<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StageHazardClass;
use Database\Factories\RiskClassRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A band of S×L scores (min_score…max_score) and the class every hazard in it gets. A null plan_class
 * means "None": the hazard is not classified. Read through App\Services\Haccp\RiskClassifier.
 */
#[Fillable(['min_score', 'max_score', 'plan_class'])]
class RiskClassRule extends Model
{
    /** @use HasFactory<RiskClassRuleFactory> */
    use HasFactory;

    /** Highest possible S×L (5 × 5). */
    public const int MAX_SCORE = 25;

    /** Form value standing for a null plan_class. */
    public const string NONE = 'NONE';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_score' => 'integer',
            'max_score' => 'integer',
            'plan_class' => StageHazardClass::class,
        ];
    }

    public function covers(int $score): bool
    {
        return $score >= $this->min_score && $score <= $this->max_score;
    }
}
