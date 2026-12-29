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
 * Courses are deactivated, never deleted (training records point at them). The card shows a cover
 * (`icon` from ICONS, `color` from COVERS), a description, the topics (one per line) and the hours.
 */
#[Fillable(['client_id', 'code', 'name', 'description', 'topics', 'validity_months', 'hours', 'icon', 'color', 'audience', 'sort_order', 'active'])]
class TrainingCourse extends Model
{
    /** @use HasFactory<TrainingCourseFactory> */
    use HasFactory, HasTranslations;

    /**
     * Icons a course cover may use (Font Awesome 6 free, solid).
     *
     * @var list<string>
     */
    public const array ICONS = [
        'fa-graduation-cap', 'fa-notes-medical', 'fa-hands-bubbles', 'fa-shield-halved', 'fa-user-shield',
        'fa-wheat-awn-circle-exclamation', 'fa-spray-can-sparkles', 'fa-kit-medical', 'fa-temperature-half',
        'fa-bug-slash', 'fa-box-open', 'fa-utensils', 'fa-fire-extinguisher', 'fa-flask', 'fa-truck-fast', 'fa-clipboard-check',
    ];

    /**
     * Cover colours: key => gradient classes (theme tokens only).
     *
     * @var array<string, string>
     */
    public const array COVERS = [
        'brand' => 'from-brand to-brand-deep',
        'teal' => 'from-teal to-teal-deep',
        'emerald' => 'from-emerald to-emerald-deep',
        'amber' => 'from-amber to-amber-deep',
        'rose' => 'from-rose to-rose-deep',
        'ink' => 'from-ink-soft to-ink',
    ];

    /** @var list<string> */
    public array $translatable = ['name', 'description', 'topics'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'validity_months' => 'integer',
            'hours' => 'integer',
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

    public function coverIcon(): string
    {
        return in_array($this->icon, self::ICONS, true) ? $this->icon : 'fa-graduation-cap';
    }

    /**
     * The cover's gradient classes; a course without a colour gets one picked from its id.
     */
    public function coverClasses(): string
    {
        $key = isset(self::COVERS[(string) $this->color]) ? (string) $this->color : array_keys(self::COVERS)[(int) $this->id % count(self::COVERS)];

        return self::COVERS[$key];
    }

    /**
     * What the edit dialogs (admin library, portal company courses) start from.
     *
     * @return array<string, mixed>
     */
    public function editPayload(): array
    {
        $both = fn (string $field): array => ['ar' => (string) $this->getTranslation($field, 'ar', false), 'en' => (string) $this->getTranslation($field, 'en', false)];

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $both('name'),
            'description' => $both('description'),
            'topics' => $both('topics'),
            'validity_months' => $this->validity_months,
            'hours' => $this->hours,
            'icon' => $this->coverIcon(),
            'color' => $this->color,
            'audience' => $this->audience->value,
            'sort_order' => $this->sort_order,
            'active' => $this->active,
        ];
    }

    /**
     * The topics taught, one per line, in the current locale.
     *
     * @return list<string>
     */
    public function topicList(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) $this->topics)), fn (string $line): bool => $line !== ''));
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
