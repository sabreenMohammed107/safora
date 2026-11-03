<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Services\Forms\LayoutConverter;
use Database\Factories\HaccpFormFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Translatable\HasTranslations;

/**
 * A HACCP form template (Sprint 4). The code (`PRP-05-F09`) is generated from the program and never
 * changes or gets reused; deleting soft-deletes so records keep their form. Only "active" forms of
 * active programs are shown to clients — there is no manual assignment (03_BUSINESS_RULES.md §4).
 *
 * @property array<string, mixed> $config
 */
#[Fillable(['code', 'eib_code', 'program_id', 'title', 'frequency', 'status', 'layout_type', 'config', 'map_path', 'sort_order'])]
class HaccpForm extends Model
{
    /** @use HasFactory<HaccpFormFactory> */
    use HasFactory, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['title', 'frequency'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProgramStatus::class,
            'layout_type' => FormLayout::class,
            'config' => 'array',
        ];
    }

    /**
     * Forms are addressed by their code in URLs.
     */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @return BelongsTo<HaccpProgram, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(HaccpProgram::class, 'program_id');
    }

    /**
     * The record fields clients fill in for this form.
     *
     * @return list<array<string, mixed>>
     */
    public function fields(): array
    {
        return app(LayoutConverter::class)->fields($this->layout_type, $this->config);
    }

    /**
     * Next code within the program, counting deleted forms so a code is never reused.
     * Call inside a transaction holding the program row lock.
     */
    public static function nextCodeFor(HaccpProgram $program): string
    {
        $prefix = $program->code.'-F';

        $highest = static::withTrashed()
            ->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return sprintf('%s%02d', $prefix, $highest + 1);
    }

    /**
     * Creates a form with the program's next code, serialised per program so two admins
     * saving at once cannot get the same code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createInProgram(HaccpProgram $program, array $attributes): self
    {
        return DB::transaction(function () use ($program, $attributes): self {
            HaccpProgram::query()->whereKey($program->getKey())->lockForUpdate()->first();

            return static::create([
                ...$attributes,
                'program_id' => $program->getKey(),
                'code' => static::nextCodeFor($program),
                'sort_order' => (int) static::withTrashed()->where('program_id', $program->getKey())->max('sort_order') + 1,
            ]);
        });
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('status', ProgramStatus::Active);
    }
}
