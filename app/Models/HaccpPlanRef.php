<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Content shared by every HACCP plan (team, methodology, decision rules, PRP matrix, monitoring and
 * deviation columns, verification programme) and the hazard bank of the CCP/OPRP library — one row per
 * key, its rows in `data` (columns: LibrarySchema::refTables()).
 *
 * @property list<array<string, mixed>> $data
 */
#[Fillable(['key', 'data'])]
class HaccpPlanRef extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /**
     * Rows of a shared table, or none when it was never seeded.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(string $key): array
    {
        return static::query()->where('key', $key)->first()?->data ?? [];
    }
}
