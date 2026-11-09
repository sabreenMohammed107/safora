<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProcessStepTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * A standard process step type (receiving, pasteurization, cooling…), shared by hazard associations and
 * the steps of branch process flows. Seeded by HazardAssociationImporter::STEP_TYPES.
 */
#[Fillable(['code', 'name', 'sort_order'])]
class ProcessStepType extends Model
{
    /** @use HasFactory<ProcessStepTypeFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    /**
     * @return HasMany<HazardAssociation, $this>
     */
    public function hazardAssociations(): HasMany
    {
        return $this->hasMany(HazardAssociation::class, 'step_type_id');
    }

    /**
     * @return HasMany<ProcessStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ProcessStep::class, 'step_type_id');
    }
}
