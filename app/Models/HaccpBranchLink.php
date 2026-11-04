<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HaccpModule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch's link to one HACCP library row (Sprint 8): `type` is the module, `ref_id` the plan
 * template, control point, critical limit or traceability product. Only linked items open for records.
 */
#[Fillable(['client_id', 'branch_id', 'type', 'ref_id', 'linked_by'])]
class HaccpBranchLink extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => HaccpModule::class,
        ];
    }

    /**
     * @return BelongsTo<ClientBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }
}
