<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProgramStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * A ready-made HACCP plan for one product (prototype 5_HACCPPlans.html). It holds the product-specific
 * sections (document data, product description, flow, hazard analysis, CCP and OPRP plans); the other
 * sections are shared by every plan (HaccpPlanRef). Each branch fills a copy once (Sprint 8).
 *
 * @property list<string>|null $sectors
 * @property list<array<string, mixed>> $product
 * @property list<array<string, mixed>> $flow
 * @property list<array<string, mixed>> $hazards
 * @property list<array<string, mixed>> $ccps
 * @property list<array<string, mixed>> $oprps
 */
#[Fillable([
    'key', 'name', 'icon', 'sectors', 'doc_no', 'version', 'issue_date', 'review_cycle', 'scope', 'doc_status',
    'product', 'flow', 'hazards', 'ccps', 'oprps', 'status',
])]
class HaccpPlanTemplate extends Model
{
    use HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'review_cycle', 'scope', 'doc_status'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sectors' => 'array',
            'issue_date' => 'date',
            'product' => 'array',
            'flow' => 'array',
            'hazards' => 'array',
            'ccps' => 'array',
            'oprps' => 'array',
            'status' => ProgramStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /**
     * Rows of one of the template's JSON tables (see LibrarySchema::planTables()).
     *
     * @return list<array<string, mixed>>
     */
    public function table(string $table): array
    {
        return $this->getAttribute($table) ?? [];
    }
}
