<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Marks that a branch's module section was filled from its template (Sprint 8). The template rows are
 * copied once per branch; after that the rows are the branch's own, even if all are deleted.
 */
#[Fillable(['branch_id', 'module', 'ref_id', 'section'])]
class HaccpSeedMark extends Model
{
    public const UPDATED_AT = null;
}
