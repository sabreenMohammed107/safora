<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProgramStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * A traceability & recall product (prototype 6_TraceabilityRecall.html) with sample rows for each of
 * the eleven tabs (LibrarySchema::traceTabs()), which show clients how to fill them in.
 *
 * @property array<string, list<array<string, mixed>>> $sample_records
 */
#[Fillable(['code', 'sector', 'name', 'category', 'notes', 'sample_records', 'status'])]
class HaccpTraceTemplate extends Model
{
    use HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'category', 'notes'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sample_records' => 'array',
            'status' => ProgramStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
