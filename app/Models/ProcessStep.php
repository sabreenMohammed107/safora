<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProcessStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * A step of a process flow, in order. Its step type (when set) is what hazard associations match on;
 * inputs and outputs say what enters and leaves it, and a rework step loops back to an earlier one.
 */
#[Fillable(['process_flow_id', 'step_type_id', 'sequence', 'name', 'description', 'inputs', 'outputs', 'rework_to_step_id'])]
class ProcessStep extends Model
{
    /** @use HasFactory<ProcessStepFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProcessFlow, $this>
     */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(ProcessFlow::class, 'process_flow_id');
    }

    /**
     * @return BelongsTo<ProcessStepType, $this>
     */
    public function stepType(): BelongsTo
    {
        return $this->belongsTo(ProcessStepType::class, 'step_type_id');
    }

    /**
     * The earlier step this one sends product back to (rework), if any.
     *
     * @return BelongsTo<ProcessStep, $this>
     */
    public function reworkTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rework_to_step_id');
    }

    /**
     * @return HasMany<HazardAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(HazardAnalysis::class);
    }
}
