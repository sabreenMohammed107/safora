<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The header a branch fills once per form (02_CLIENT_PORTAL.md "رأس النموذج"): who keeps the record,
 * period, review date, approval status and the prepared / reviewed / approved by block. Printed on top
 * of the branch's records.
 *
 * @property array<string, string|null> $header
 */
#[Fillable(['client_id', 'branch_id', 'form_id', 'header', 'updated_by'])]
class HaccpFormHeader extends Model
{
    /**
     * Header fields in display order (facility, branch and program come from the data itself).
     *
     * @var list<string>
     */
    public const array FIELDS = [
        'record_owner', 'version', 'period', 'review_date', 'approval_status',
        'prepared_by', 'reviewed_by', 'approved_by', 'approval_date',
    ];

    /**
     * Date-valued header fields.
     *
     * @var list<string>
     */
    public const array DATE_FIELDS = ['review_date', 'approval_date'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'header' => 'array',
        ];
    }
}
