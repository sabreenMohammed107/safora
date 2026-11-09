<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HazardGroup;
use Database\Factories\HazardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * A hazard in the library (HZ-B-001 Salmonella spp., HZ-P-001 metal fragments…). Hazard associations
 * say in which sectors, products and steps it is expected; branch hazard analyses point at it.
 */
#[Fillable(['code', 'group', 'sub_type', 'name', 'source', 'typical_severity'])]
class Hazard extends Model
{
    /** @use HasFactory<HazardFactory> */
    use HasFactory, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'sub_type'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'group' => HazardGroup::class,
            'typical_severity' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @return HasMany<HazardAssociation, $this>
     */
    public function associations(): HasMany
    {
        return $this->hasMany(HazardAssociation::class);
    }

    /**
     * @return HasMany<HazardAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(HazardAnalysis::class);
    }

    #[Scope]
    protected function inGroup(Builder $query, HazardGroup $group): Builder
    {
        return $query->where('group', $group);
    }

    /**
     * Code or name (either language) contains the term.
     */
    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $inner) => $inner->where('code', 'like', $like)
            ->orWhere('name->ar', 'like', $like)
            ->orWhere('name->en', 'like', $like));
    }

    /**
     * The next free code in a group, e.g. HZ-B-014 (deleted codes are never reused).
     */
    public static function nextCode(HazardGroup $group): string
    {
        $prefix = 'HZ-'.$group->codePrefix().'-';

        $highest = static::withTrashed()
            ->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        return sprintf('%s%03d', $prefix, $highest + 1);
    }
}
