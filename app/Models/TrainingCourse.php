<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TrainingAudience;
use Database\Factories\TrainingCourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * A training course: SAFORA's library (`client_id` null, TRN-01…, edited at admin «الدورات التدريبية»)
 * or a company's own (CT-01…). `validity_months` null = never expires; `audience` = who must hold it.
 * Courses are deactivated, never deleted (training records point at them).
 */
#[Fillable(['client_id', 'code', 'name', 'validity_months', 'audience', 'sort_order', 'active'])]
class TrainingCourse extends Model
{
    /** @use HasFactory<TrainingCourseFactory> */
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
            'validity_months' => 'integer',
            'audience' => TrainingAudience::class,
            'sort_order' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<EmployeeTraining, $this>
     */
    public function trainings(): HasMany
    {
        return $this->hasMany(EmployeeTraining::class);
    }

    public function isSafora(): bool
    {
        return $this->client_id === null;
    }

    public function expires(): bool
    {
        return $this->validity_months !== null && $this->validity_months > 0;
    }

    /**
     * SAFORA's library (`client_id` null).
     */
    #[Scope]
    protected function library(Builder $query): Builder
    {
        return $query->whereNull('client_id');
    }

    /**
     * Courses a company can use: SAFORA's and its own, active only, in display order.
     */
    #[Scope]
    protected function availableTo(Builder $query, int $clientId): Builder
    {
        return $query->where('active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('client_id')->orWhere('client_id', $clientId))
            ->orderByRaw('client_id is not null')
            ->orderBy('sort_order')
            ->orderBy('code');
    }
}
