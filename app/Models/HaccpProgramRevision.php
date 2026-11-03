<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry of a company's revision log for a PRP program: saved, internally reviewed or restored to
 * the SAFORA template, with the version, the person and an optional note.
 */
#[Fillable(['client_id', 'program_id', 'version', 'action', 'status', 'person', 'note', 'created_at'])]
#[WithoutTimestamps]
class HaccpProgramRevision extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'version' => 'integer',
        ];
    }
}
